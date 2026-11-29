<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;
use App\Widgets\Detail\DetailTables;

class GscPerformance extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Gsc);
        if (! $this->metrics->hasData($src, $range)) {
            return $this->empty('Chưa có dữ liệu. Lưu ý Search Console trễ khoảng 2–3 ngày.');
        }

        $prev = $range->previous();
        $clicks = $this->metrics->series($src, 'clicks', $range);
        $impr = $this->metrics->series($src, 'impressions', $range);

        $series = [
            ['name' => 'Lượt nhấp', 'data' => array_values($clicks), 'type' => 'line', 'axis' => 0],
            ['name' => 'Lượt hiển thị', 'data' => array_values($impr), 'type' => 'line', 'axis' => 1, 'muted' => true],
        ];
        if ($prev) {
            $series[] = ['name' => 'Lượt nhấp (kỳ trước)', 'data' => $this->alignCompare($this->metrics->series($src, 'clicks', $prev), $range->days()), 'type' => 'line', 'axis' => 0, 'compare' => true];
        }

        $totals = fn ($r) => $r ? [
            'clicks' => $this->metrics->sum($src, 'clicks', $r),
            'impressions' => $this->metrics->sum($src, 'impressions', $r),
            'position' => $this->weightedPosition($this->metrics->series($src, 'position', $r), $this->metrics->series($src, 'impressions', $r)),
        ] : null;
        $cur = $totals($range);
        $old = $totals($prev);
        $ctr = M::safeDiv($cur['clicks'], $cur['impressions']);
        $ctrOld = $old ? M::safeDiv($old['clicks'], $old['impressions']) : null;

        return [
            'kind' => 'line',
            'x' => $range->dates(),
            'series' => $series,
            'axes' => [['format' => 'number'], ['format' => 'number']],
            'annotations' => $this->annotations($company, $range),
            'summary' => [
                ['label' => 'Lượt nhấp', 'value' => $cur['clicks'], 'format' => 'number', 'delta' => M::delta($cur['clicks'], $old['clicks'] ?? null)],
                ['label' => 'Lượt hiển thị', 'value' => $cur['impressions'], 'format' => 'number', 'delta' => M::delta($cur['impressions'], $old['impressions'] ?? null)],
                ['label' => 'CTR', 'value' => $ctr, 'format' => 'percent', 'delta' => M::delta($ctr, $ctrOld)],
                // Vị trí: số nhỏ hơn là tốt hơn
                ['label' => 'Vị trí TB', 'value' => $cur['position'], 'format' => 'position', 'delta' => M::delta($cur['position'], $old['position'] ?? null), 'invert' => true],
            ],
        ];
    }

    private function weightedPosition(array $positions, array $impressions): ?float
    {
        $w = 0.0;
        $sum = 0.0;
        foreach ($positions as $date => $p) {
            $i = $impressions[$date] ?? 0;
            if ($p !== null && $i) {
                $sum += $p * $i;
                $w += $i;
            }
        }

        return $w > 0 ? round($sum / $w, 1) : null;
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Gsc);
        $daily = $this->daily($src, ['clicks' => 'clicks', 'impressions' => 'impressions', 'position' => 'position'], $range);

        return [DetailTables::byDate('Hiệu suất tìm kiếm theo thời gian', [
            ['key' => 'clicks', 'label' => 'Lượt nhấp', 'format' => 'number'],
            ['key' => 'impressions', 'label' => 'Lượt hiển thị', 'format' => 'number'],
            ['key' => 'ctr', 'label' => 'CTR', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'clicks', 'den' => 'impressions'],
            ['key' => 'position', 'label' => 'Vị trí TB', 'format' => 'position', 'agg' => 'wavg', 'weight' => 'impressions'],
        ], $daily, $range->group)];
    }
}
