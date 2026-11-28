<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;

class Ga4Traffic extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);
        if (! $this->metrics->hasData($src, $range)) {
            return $this->empty();
        }

        $prev = $range->previous();
        $n = $range->days();
        $series = [
            ['name' => 'Phiên', 'data' => array_values($this->metrics->series($src, 'sessions', $range)), 'type' => 'line', 'axis' => 0],
            ['name' => 'Người dùng', 'data' => array_values($this->metrics->series($src, 'totalUsers', $range)), 'type' => 'line', 'axis' => 0],
            ['name' => 'Chuyển đổi', 'data' => array_values($this->metrics->series($src, 'keyEvents', $range)), 'type' => 'bar', 'axis' => 1, 'tone' => 'neutral'],
        ];
        if ($prev) {
            $series[] = ['name' => 'Phiên (kỳ trước)', 'data' => $this->alignCompare($this->metrics->series($src, 'sessions', $prev), $n), 'type' => 'line', 'axis' => 0, 'compare' => true];
        }

        $sum = fn ($m, $r) => $r ? $this->metrics->sum($src, $m, $r) : null;
        $er = fn ($r) => $r ? M::safeDiv($sum('engagedSessions', $r), $sum('sessions', $r)) : null;
        $cr = fn ($r) => $r ? M::safeDiv($sum('keyEvents', $r), $sum('sessions', $r)) : null;

        return [
            'kind' => 'line',
            'x' => $range->dates(),
            'series' => $series,
            'axes' => [['format' => 'number'], ['format' => 'number']],
            'annotations' => $this->annotations($company, $range),
            'summary' => [
                ['label' => 'Phiên', 'value' => $sum('sessions', $range), 'format' => 'number', 'delta' => M::delta($sum('sessions', $range), $sum('sessions', $prev))],
                ['label' => 'Tỷ lệ tương tác', 'value' => $er($range), 'format' => 'percent', 'delta' => M::delta($er($range), $er($prev))],
                ['label' => 'Tỷ lệ chuyển đổi', 'value' => $cr($range), 'format' => 'percent', 'delta' => M::delta($cr($range), $cr($prev))],
            ],
        ];
    }
}
