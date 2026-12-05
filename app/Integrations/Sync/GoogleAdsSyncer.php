<?php

namespace App\Integrations\Sync;

use App\Integrations\Google\GoogleAdsApi;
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

    public function __construct(private GoogleAdsApi $ads) {}

    public function latestAvailableDate(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    public function sync(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings): int
    {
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
        $values = [
            'cost' => (float) ($m['costMicros'] ?? 0) / 1_000_000,
            'impressions' => (float) ($m['impressions'] ?? 0),
            'clicks' => (float) ($m['clicks'] ?? 0),
            'conversions' => (float) ($m['conversions'] ?? 0),
            'conversions_value' => (float) ($m['conversionsValue'] ?? 0),
        ];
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
