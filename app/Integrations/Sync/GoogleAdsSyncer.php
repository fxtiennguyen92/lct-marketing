<?php

namespace App\Integrations\Sync;

use App\Integrations\Google\GoogleAdsApi;
use App\Integrations\Google\GoogleApi;
use App\Integrations\IntegrationException;
use App\Models\DataSource;
use Carbon\CarbonImmutable;

/**
 * Google Ads: tổng theo ngày + phân tích theo chiến dịch, loại chiến dịch, thiết bị và từ khoá tìm kiếm.
 * Chi phí lưu theo đơn vị tiền của tài khoản (cost_micros / 1.000.000).
 *
 * Chiều lưu trong metrics_daily:
 *   ''             tổng tài khoản
 *   campaign       tên chiến dịch
 *   channel_type   loại chiến dịch (SEARCH, PERFORMANCE_MAX…), cộng từ dòng chiến dịch
 *   device         MOBILE, DESKTOP, TABLET, CONNECTED_TV, OTHER
 *   search_term    từ khoá khách gõ (chỉ những từ có click)
 */
class GoogleAdsSyncer implements Syncer
{
    public const METRICS = ['cost', 'impressions', 'clicks', 'conversions', 'conversions_value'];

    private const SELECT = 'metrics.cost_micros, metrics.impressions, metrics.clicks, metrics.conversions, metrics.conversions_value';

    /** Chỉ số GA4 tương ứng (GA4 nhận chi phí/click/hiển thị từ tài khoản Google Ads đã liên kết). */
    public const GA4_METRICS = [
        'cost' => 'advertiserAdCost', 'impressions' => 'advertiserAdImpressions', 'clicks' => 'advertiserAdClicks',
        'conversions' => 'keyEvents', 'conversions_value' => 'totalRevenue',
    ];

    /** Giá trị GA4 dùng cho phiên không đến từ Google Ads. */
    private const GA4_NOT_ADS = ['', '(not set)', '(organic)', '(direct)', '(referral)', '(none)'];

    public function __construct(private GoogleAdsApi $ads, private GoogleApi $google) {}

    /** Nguồn Google Ads đọc qua GA4 (external_id "ga4:123456789") thay vì Google Ads API. */
    public static function viaGa4(DataSource $source): bool
    {
        return str_starts_with((string) $source->external_id, 'ga4:');
    }

    /**
     * Tổng chi phí/click Google Ads trong GA4 (dùng để kiểm tra liên kết GA4 ↔ Google Ads).
     *
     * @return array{cost: float, clicks: float, campaigns: int, currency: ?string}
     */
    public function ga4Check(string $property, int $days = 30): array
    {
        [$data, $currency] = $this->ga4Grouped($property, [['startDate' => "{$days}daysAgo", 'endDate' => 'today']], 'sessionGoogleAdsCampaignName');
        $cost = $clicks = 0;
        $campaigns = [];
        foreach ($data as $byKey) {
            foreach ($byKey as $name => $v) {
                $cost += $v['cost'];
                $clicks += $v['clicks'];
                $campaigns[$name] = true;
            }
        }

        return ['cost' => $cost, 'clicks' => $clicks, 'campaigns' => count($campaigns), 'currency' => $currency];
    }

    public function latestAvailableDate(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    public function sync(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings): int
    {
        if (self::viaGa4($source)) {
            return $this->syncViaGa4($source, $from, $to, $writer, $warnings);
        }

        $id = $source->external_id;
        $login = $source->meta['login_customer_id'] ?? null;
        $where = "segments.date BETWEEN '{$from->format('Y-m-d')}' AND '{$to->format('Y-m-d')}'";
        $rows = 0;

        // Tổng theo ngày
        $totals = [];
        foreach ($this->ads->search($id, $login, 'SELECT segments.date, '.self::SELECT." FROM customer WHERE {$where}") as $r) {
            $this->add($totals, $r['segments']['date'], '', $r['metrics'] ?? []);
        }
        $rows += $this->write($source, $writer, $totals, '');

        // Từng phần dưới đây lỗi thì vẫn giữ số tổng, ghi cảnh báo
        $parts = [
            'campaign' => fn () => $this->campaigns($id, $login, $where),
            'device' => fn () => ['device' => $this->grouped($id, $login, 'SELECT segments.date, segments.device, '.self::SELECT." FROM customer WHERE {$where}", fn ($r) => $r['segments']['device'] ?? 'UNKNOWN')],
            'search_term' => fn () => ['search_term' => $this->grouped($id, $login,
                'SELECT segments.date, search_term_view.search_term, '.self::SELECT." FROM search_term_view WHERE {$where} AND metrics.clicks > 0 ORDER BY metrics.clicks DESC LIMIT ".(int) config('integrations.google_ads.search_term_limit', 5000),
                fn ($r) => $r['searchTermView']['searchTerm'] ?? '')],
        ];
        foreach ($parts as $name => $fetch) {
            try {
                foreach ($fetch() as $dimension => $data) {
                    $writer->clearOpen($source, 'metrics_daily', $from->format('Y-m-d'), $to->format('Y-m-d'), [['dimension', '=', $dimension]]);
                    $rows += $this->write($source, $writer, $data, $dimension);
                }
            } catch (IntegrationException $e) {
                $warnings[] = "{$name}: {$e->getMessage()}";
            }
        }

        return $rows;
    }

    /**
     * Cách thay thế khi Cloud project chưa được duyệt Google Ads API: đọc số liệu Google Ads từ GA4
     * của khách (GA4 đã liên kết với tài khoản Ads). external_id có dạng "ga4:{mã property}".
     *
     * Khác với đọc API trực tiếp: "chuyển đổi" là key event của GA4 trong các phiên đến từ Google Ads,
     * giá trị chuyển đổi là doanh thu GA4; chiến dịch không còn chạy trong kỳ sẽ không có dòng.
     */
    private function syncViaGa4(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings): int
    {
        $property = substr($source->external_id, 4);
        $range = [['startDate' => $from->format('Y-m-d'), 'endDate' => $to->format('Y-m-d')]];
        $rows = 0;

        // Chiến dịch → tổng theo ngày (cộng các chiến dịch, bỏ phiên không đến từ Ads)
        [$byCampaign, $currency] = $this->ga4Grouped($property, $range, 'sessionGoogleAdsCampaignName');
        if ($currency && $currency !== ($source->meta['currency'] ?? null)) {
            $source->update(['meta' => ['currency' => $currency] + (array) $source->meta]);
        }
        $totals = [];
        foreach ($byCampaign as $date => $keys) {
            foreach ($keys as $values) {
                $this->addValues($totals, $date, '', $values);
            }
        }
        $rows += $this->write($source, $writer, $totals, '');

        $parts = ['campaign' => fn () => $byCampaign];
        foreach (['channel_type' => 'sessionGoogleAdsCampaignType', 'device' => 'deviceCategory', 'search_term' => 'sessionGoogleAdsQuery'] as $dimension => $ga4Dimension) {
            $parts[$dimension] = fn () => $this->ga4Grouped($property, $range, $ga4Dimension,
                $ga4Dimension === 'deviceCategory' ? 'sessionGoogleAdsCampaignName' : null)[0];
        }
        foreach ($parts as $dimension => $fetch) {
            try {
                $data = $fetch();
                $writer->clearOpen($source, 'metrics_daily', $from->format('Y-m-d'), $to->format('Y-m-d'), [['dimension', '=', $dimension]]);
                $rows += $this->write($source, $writer, $data, $dimension);
            } catch (IntegrationException $e) {
                if ($e->needsReauth) {
                    throw $e;
                }
                $warnings[] = "GA4 {$dimension}: {$e->getMessage()}";
            }
        }

        return $rows;
    }

    /**
     * Một báo cáo GA4 theo ngày + một chiều, đổi sang tên chỉ số của Google Ads.
     * $adsOnly: chiều dùng để lọc chỉ giữ phiên từ Google Ads (khi chiều chính không tự loại phiên khác, vd thiết bị).
     *
     * @return array{0: array<string, array<string, array<string, float>>>, 1: ?string} [dữ liệu, đơn vị tiền]
     */
    private function ga4Grouped(string $property, array $range, string $dimension, ?string $adsOnly = null): array
    {
        $report = $this->google->ga4RunReport($property, array_filter([
            'dateRanges' => $range,
            'dimensions' => [['name' => 'date'], ['name' => $dimension]],
            'metrics' => array_map(fn ($m) => ['name' => $m], array_values(self::GA4_METRICS)),
            'dimensionFilter' => $adsOnly ? ['notExpression' => ['filter' => ['fieldName' => $adsOnly, 'inListFilter' => ['values' => self::GA4_NOT_ADS]]]] : null,
            'limit' => 100000,
        ]));
        $keys = array_keys(self::GA4_METRICS);
        $out = [];
        foreach ($report['rows'] ?? [] as $row) {
            $value = (string) ($row['dimensionValues'][1]['value'] ?? '');
            if ($adsOnly === null && in_array($value, self::GA4_NOT_ADS, true)) {
                continue;
            }
            $values = [];
            foreach ($keys as $i => $k) {
                $values[$k] = (float) ($row['metricValues'][$i]['value'] ?? 0);
            }
            // Dòng không có chi phí, click lẫn chuyển đổi: không phải dữ liệu quảng cáo
            if (array_sum($values) <= 0) {
                continue;
            }
            $d = $row['dimensionValues'][0]['value'];
            $this->addValues($out, substr($d, 0, 4).'-'.substr($d, 4, 2).'-'.substr($d, 6, 2), $value, $values);
        }

        return [$out, $report['metadata']['currencyCode'] ?? null];
    }

    /** Chiến dịch và loại chiến dịch (cộng từ cùng các dòng). */
    private function campaigns(string $id, ?string $login, string $where): array
    {
        $byCampaign = [];
        $byType = [];
        $rows = $this->ads->search($id, $login, 'SELECT segments.date, campaign.id, campaign.name, campaign.advertising_channel_type, '.self::SELECT." FROM campaign WHERE {$where} AND metrics.impressions > 0");
        foreach ($rows as $r) {
            $date = $r['segments']['date'];
            $this->add($byCampaign, $date, (string) ($r['campaign']['name'] ?? $r['campaign']['id']), $r['metrics'] ?? []);
            $this->add($byType, $date, (string) ($r['campaign']['advertisingChannelType'] ?? 'UNKNOWN'), $r['metrics'] ?? []);
        }

        return ['campaign' => $byCampaign, 'channel_type' => $byType];
    }

    private function grouped(string $id, ?string $login, string $query, callable $key): array
    {
        $out = [];
        foreach ($this->ads->search($id, $login, $query) as $r) {
            $k = (string) $key($r);
            if ($k !== '') {
                $this->add($out, $r['segments']['date'], $k, $r['metrics'] ?? []);
            }
        }

        return $out;
    }

    /** Cộng dồn: cùng một ngày/giá trị chiều có thể xuất hiện nhiều dòng (vd cùng từ khoá ở nhiều nhóm quảng cáo). */
    private function add(array &$acc, string $date, string $key, array $m): void
    {
        $this->addValues($acc, $date, $key, [
            'cost' => (float) ($m['costMicros'] ?? 0) / 1_000_000,
            'impressions' => (float) ($m['impressions'] ?? 0),
            'clicks' => (float) ($m['clicks'] ?? 0),
            'conversions' => (float) ($m['conversions'] ?? 0),
            'conversions_value' => (float) ($m['conversionsValue'] ?? 0),
        ]);
    }

    private function addValues(array &$acc, string $date, string $key, array $values): void
    {
        foreach ($values as $metric => $v) {
            $acc[$date][$key][$metric] = ($acc[$date][$key][$metric] ?? 0) + $v;
        }
    }

    private function write(DataSource $source, MetricWriter $writer, array $data, string $dimension): int
    {
        return $writer->writeMetrics($source, (function () use ($data, $dimension) {
            foreach ($data as $date => $byKey) {
                foreach ($byKey as $key => $metrics) {
                    foreach ($metrics as $metric => $v) {
                        yield $dimension === ''
                            ? ['date' => $date, 'metric' => $metric, 'value' => $v]
                            : ['date' => $date, 'metric' => $metric, 'value' => $v, 'dimension' => $dimension, 'dimension_value' => $key];
                    }
                }
            }
        })());
    }
}
