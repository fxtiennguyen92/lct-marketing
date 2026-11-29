<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;

class Ga4LandingPages extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);
        $rows = $this->metrics->breakdown($src, 'landingPage', ['sessions', 'engagedSessions', 'keyEvents'], $range);
        if (! $rows) {
            return $this->empty();
        }

        $out = [];
        foreach ($rows as $page => $m) {
            $s = $m['sessions'] ?? 0;
            $out[] = [
                'page' => $page === '' ? '(không xác định)' : $page,
                'sessions' => $s,
                'engagement' => M::safeDiv($m['engagedSessions'] ?? 0, $s),
                'conversions' => $m['keyEvents'] ?? 0,
                'cr' => M::safeDiv($m['keyEvents'] ?? 0, $s),
            ];
        }
        usort($out, fn ($a, $b) => $b['sessions'] <=> $a['sessions']);

        return [
            'kind' => 'table',
            'columns' => [
                ['key' => 'page', 'label' => 'Trang đích', 'format' => 'path'],
                ['key' => 'sessions', 'label' => 'Phiên', 'format' => 'number', 'align' => 'right'],
                ['key' => 'engagement', 'label' => 'Tương tác', 'format' => 'percent', 'align' => 'right'],
                ['key' => 'conversions', 'label' => 'Chuyển đổi', 'format' => 'number', 'align' => 'right'],
                ['key' => 'cr', 'label' => 'Tỷ lệ CĐ', 'format' => 'percent', 'align' => 'right'],
            ],
            'rows' => array_slice($out, 0, $this->limit($settings, 25)),
        ];
    }

    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $data = $this->data($company, $range, ['detail' => true] + $settings);

        return $data['kind'] === 'table'
            ? $this->topBars($data['rows'], 'page', ['sessions' => 'Phiên', 'conversions' => 'Chuyển đổi'], extra: ['note' => '10 trang đích nhiều phiên nhất.'])
            : $data;
    }
}
