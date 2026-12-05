<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Models\DataSource;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;

/**
 * Phần dùng chung của các widget Google Ads: tổng, chỉ số suy ra (CTR, CPC, CPA, ROAS), nhãn tiếng Việt.
 * Chi phí và giá trị chuyển đổi theo đơn vị tiền của tài khoản quảng cáo.
 */
abstract class AdsWidget extends BaseWidget
{
    protected const CHANNEL_TYPES = [
        'SEARCH' => 'Tìm kiếm', 'PERFORMANCE_MAX' => 'Performance Max', 'DISPLAY' => 'Hiển thị', 'VIDEO' => 'Video (YouTube)',
        'SHOPPING' => 'Mua sắm', 'DEMAND_GEN' => 'Demand Gen', 'DISCOVERY' => 'Demand Gen', 'MULTI_CHANNEL' => 'Ứng dụng',
        'LOCAL' => 'Địa phương', 'SMART' => 'Thông minh', 'LOCAL_SERVICES' => 'Dịch vụ địa phương', 'HOTEL' => 'Khách sạn', 'TRAVEL' => 'Du lịch',
        // Tên GA4 trả về khi đọc qua GA4
        'Search' => 'Tìm kiếm', 'Performance Max' => 'Performance Max', 'Display' => 'Hiển thị', 'Video' => 'Video (YouTube)',
        'Shopping' => 'Mua sắm', 'Demand Gen' => 'Demand Gen', 'Discovery' => 'Demand Gen', 'App' => 'Ứng dụng', 'Smart' => 'Thông minh',
        'Local' => 'Địa phương', 'Hotel' => 'Khách sạn', 'Cross-network' => 'Performance Max',
    ];

    protected const DEVICES = [
        'MOBILE' => 'Điện thoại', 'DESKTOP' => 'Máy tính', 'TABLET' => 'Máy tính bảng', 'CONNECTED_TV' => 'TV', 'OTHER' => 'Khác',
        'mobile' => 'Điện thoại', 'desktop' => 'Máy tính', 'tablet' => 'Máy tính bảng', 'smart tv' => 'TV',
    ];

    protected function ads(Company $company): ?DataSource
    {
        return $this->source($company, Provider::GoogleAds);
    }

    protected function currency(DataSource $src): string
    {
        return (string) ($src->meta['currency'] ?? '');
    }

    /** "Chi phí (VND)" */
    protected function money(DataSource $src, string $label): string
    {
        return $this->currency($src) ? "{$label} ({$this->currency($src)})" : $label;
    }

    /** @return array{cost: float, impressions: float, clicks: float, conversions: float, conversions_value: float} */
    protected function totals(DataSource $src, DateRange $range): array
    {
        $out = [];
        foreach (['cost', 'impressions', 'clicks', 'conversions', 'conversions_value'] as $m) {
            $out[$m] = $this->metrics->sum($src, $m, $range);
        }

        return $out;
    }

    /** Thêm CTR, CPC, tỷ lệ chuyển đổi, CPA, ROAS vào một dòng có các chỉ số gốc. */
    protected static function derive(array $m): array
    {
        $cost = (float) ($m['cost'] ?? 0);
        $clicks = (float) ($m['clicks'] ?? 0);
        $conv = (float) ($m['conversions'] ?? 0);
        $value = (float) ($m['conversions_value'] ?? 0);

        return $m + [
            'ctr' => M::safeDiv($clicks, (float) ($m['impressions'] ?? 0)),
            'cpc' => M::safeDiv($cost, $clicks),
            'conv_rate' => M::safeDiv($conv, $clicks),
            'cpa' => M::safeDiv($cost, $conv),
            // ROAS chỉ có nghĩa khi tài khoản có gán giá trị cho chuyển đổi
            'roas' => $value > 0 ? M::safeDiv($value, $cost) : null,
        ];
    }

    /** Có ghi giá trị chuyển đổi không (để ẩn cột ROAS khi không có). */
    protected function hasValue(DataSource $src, DateRange $range): bool
    {
        return $this->metrics->sum($src, 'conversions_value', $range) > 0;
    }

    /**
     * Cột bảng đầy đủ cho chiến dịch / loại / thiết bị / từ khoá.
     *
     * @return list<array>
     */
    protected function columns(DataSource $src, string $key, string $label, bool $roas, bool $compact = false): array
    {
        $cols = [
            ['key' => $key, 'label' => $label],
            ['key' => 'cost', 'label' => $this->money($src, 'Chi phí'), 'format' => 'money', 'align' => 'right', 'bar' => true],
            ['key' => 'impressions', 'label' => 'Hiển thị', 'format' => 'number', 'align' => 'right', 'compact_hide' => true],
            ['key' => 'clicks', 'label' => 'Click', 'format' => 'number', 'align' => 'right'],
            ['key' => 'ctr', 'label' => 'CTR', 'format' => 'percent', 'align' => 'right', 'compact_hide' => true],
            ['key' => 'cpc', 'label' => 'CPC TB', 'format' => 'money', 'align' => 'right', 'compact_hide' => true],
            ['key' => 'conversions', 'label' => 'Chuyển đổi', 'format' => 'decimal', 'align' => 'right'],
            ['key' => 'conv_rate', 'label' => 'Tỷ lệ CĐ', 'format' => 'percent', 'align' => 'right', 'compact_hide' => true],
            ['key' => 'cpa', 'label' => 'CPA', 'format' => 'money', 'align' => 'right'],
        ];
        if ($roas) {
            $cols[] = ['key' => 'conversions_value', 'label' => $this->money($src, 'Giá trị CĐ'), 'format' => 'money', 'align' => 'right', 'compact_hide' => true];
            $cols[] = ['key' => 'roas', 'label' => 'ROAS', 'format' => 'decimal', 'align' => 'right'];
        }
        if ($compact) {
            $cols = array_values(array_filter($cols, fn ($c) => ! ($c['compact_hide'] ?? false)));
        }

        return array_map(fn ($c) => array_diff_key($c, ['compact_hide' => 1]), $cols);
    }

    /**
     * Các dòng theo một chiều, đã suy ra chỉ số và sắp theo chi phí giảm dần.
     *
     * @return list<array>
     */
    protected function rows(DataSource $src, string $dimension, string $key, DateRange $range, array $labels = [], string $sort = 'cost'): array
    {
        $data = $this->metrics->breakdown($src, $dimension, ['cost', 'impressions', 'clicks', 'conversions', 'conversions_value'], $range);
        $rows = [];
        foreach ($data as $value => $m) {
            $rows[] = self::derive([$key => $labels[$value] ?? $value] + $m);
        }
        usort($rows, fn ($a, $b) => ($b[$sort] ?? 0) <=> ($a[$sort] ?? 0));

        return $rows;
    }
}
