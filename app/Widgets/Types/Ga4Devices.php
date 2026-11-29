<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;

class Ga4Devices extends BaseWidget
{
    private const LABELS = ['desktop' => 'Máy tính', 'mobile' => 'Điện thoại', 'tablet' => 'Máy tính bảng', 'smart tv' => 'TV'];

    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Ga4);
        $rows = $this->metrics->breakdown($src, 'deviceCategory', ['sessions', 'keyEvents'], $range);
        if (! $rows) {
            return $this->empty();
        }
        uasort($rows, fn ($a, $b) => ($b['sessions'] ?? 0) <=> ($a['sessions'] ?? 0));

        return [
            'kind' => 'table',
            'columns' => [
                ['key' => 'device', 'label' => 'Thiết bị'],
                ['key' => 'sessions', 'label' => 'Phiên', 'format' => 'number', 'align' => 'right', 'bar' => true],
                ['key' => 'cr', 'label' => 'Tỷ lệ CĐ', 'format' => 'percent', 'align' => 'right'],
            ],
            'rows' => array_map(fn ($k, $m) => [
                'device' => self::LABELS[strtolower($k)] ?? $k,
                'sessions' => $m['sessions'] ?? 0,
                'cr' => M::safeDiv($m['keyEvents'] ?? 0, $m['sessions'] ?? 0),
            ], array_keys($rows), $rows),
        ];
    }

    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $data = $this->data($company, $range, $settings);

        return $data['kind'] === 'table' ? $this->topBars($data['rows'], 'device', ['sessions' => 'Phiên']) : $data;
    }
}
