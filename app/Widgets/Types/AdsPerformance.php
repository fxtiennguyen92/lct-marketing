<?php

namespace App\Widgets\Types;

use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\Detail\DetailTables;

class AdsPerformance extends AdsWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);
        if (! $this->metrics->hasData($src, $range)) {
            return $this->empty();
        }

        $prev = $range->previous();
        $n = $range->days();
        $series = [
            ['name' => $this->money($src, 'Chi phí'), 'data' => array_values($this->metrics->series($src, 'cost', $range)), 'type' => 'bar', 'axis' => 0, 'tone' => 'neutral'],
            ['name' => 'Chuyển đổi', 'data' => array_values($this->metrics->series($src, 'conversions', $range)), 'type' => 'line', 'axis' => 1],
        ];
        if ($prev) {
            $series[] = ['name' => 'Chuyển đổi (kỳ trước)', 'data' => $this->alignCompare($this->metrics->series($src, 'conversions', $prev), $n), 'type' => 'line', 'axis' => 1, 'compare' => true];
        }

        $cur = self::derive($this->totals($src, $range));
        $old = $prev ? self::derive($this->totals($src, $prev)) : [];
        $item = fn (string $label, string $key, string $format, bool $invert = false) => [
            'label' => $label, 'value' => $cur[$key], 'format' => $format, 'invert' => $invert,
            'delta' => M::delta($cur[$key], $old[$key] ?? null),
        ];

        $summary = [
            $item($this->money($src, 'Chi phí'), 'cost', 'money'),
            $item('Click', 'clicks', 'number'),
            $item('CTR', 'ctr', 'percent'),
            $item('CPC TB', 'cpc', 'money', true),
            $item('Chuyển đổi', 'conversions', 'decimal'),
            $item('CPA', 'cpa', 'money', true),
        ];
        if ($cur['roas'] !== null) {
            $summary[] = $item('ROAS', 'roas', 'decimal');
        }

        return [
            'kind' => 'line',
            'x' => $range->dates(),
            'series' => $series,
            'axes' => [['format' => 'money'], ['format' => 'decimal']],
            'annotations' => $this->annotations($company, $range),
            'summary' => $summary,
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->ads($company);
        $daily = $this->daily($src, [
            'cost' => 'cost', 'impressions' => 'impressions', 'clicks' => 'clicks', 'conversions' => 'conversions', 'value' => 'conversions_value',
        ], $range);

        // Tỷ lệ được tính lại từ tổng khi gom tuần/tháng
        return [DetailTables::byDate('Google Ads theo thời gian', [
            ['key' => 'cost', 'label' => $this->money($src, 'Chi phí'), 'format' => 'money'],
            ['key' => 'impressions', 'label' => 'Hiển thị', 'format' => 'number'],
            ['key' => 'clicks', 'label' => 'Click', 'format' => 'number'],
            ['key' => 'ctr', 'label' => 'CTR', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'clicks', 'den' => 'impressions'],
            ['key' => 'cpc', 'label' => 'CPC TB', 'format' => 'money', 'agg' => 'ratio', 'num' => 'cost', 'den' => 'clicks'],
            ['key' => 'conversions', 'label' => 'Chuyển đổi', 'format' => 'decimal'],
            ['key' => 'conv_rate', 'label' => 'Tỷ lệ chuyển đổi', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'conversions', 'den' => 'clicks'],
            ['key' => 'cpa', 'label' => 'CPA', 'format' => 'money', 'agg' => 'ratio', 'num' => 'cost', 'den' => 'conversions'],
            ['key' => 'value', 'label' => $this->money($src, 'Giá trị chuyển đổi'), 'format' => 'money', 'hidden' => ! $this->hasValue($src, $range)],
            ['key' => 'roas', 'label' => 'ROAS', 'format' => 'decimal', 'agg' => 'ratio', 'num' => 'value', 'den' => 'cost', 'hidden' => ! $this->hasValue($src, $range)],
        ], $daily, $range->group)];
    }
}
