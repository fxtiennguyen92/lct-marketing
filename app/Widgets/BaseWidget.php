<?php

namespace App\Widgets;

use App\Enums\Provider;
use App\Models\Company;
use App\Models\DataSource;
use App\Support\DateRange;
use App\Support\MetricRepository;

/**
 * Mỗi widget trả về một mảng có khóa "kind" để frontend biết cách vẽ:
 *  - kpis:     items[{label, value, format, delta, invert, spark[], source}]
 *  - line:     x[], series[{name, data[], type, axis, compare, color}], axes[{format, inverse}], annotations[], summary[]
 *  - bar:      categories[], series[{name, data[], format}], horizontal, format
 *  - table:    columns[{key, label, format, align}], rows[]
 *  - posts:    items[{thumbnail, message, permalink, published_at, metrics{}}]
 *  - heatmap:  days[], hours[], data[[hour, day, value]], format
 *  - list:     items[{title, detail, tone, delta}]
 *  - composite: parts[] (mỗi phần là một khối như trên)
 */
abstract class BaseWidget
{
    public function __construct(protected MetricRepository $metrics) {}

    abstract public function data(Company $company, DateRange $range, array $settings = []): array;

    protected function source(Company $company, Provider $provider): ?DataSource
    {
        $source = $company->dataSources->firstWhere('provider', $provider);

        return $source?->isReady() ? $source : null;
    }

    /** Ghi chú sự kiện trong khoảng thời gian, dùng cho biểu đồ đường. */
    protected function annotations(Company $company, DateRange $range): array
    {
        return $company->annotations()
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->orderBy('date')
            ->get()
            ->map(fn ($a) => ['date' => $a->date->format('Y-m-d'), 'label' => $a->label])
            ->all();
    }

    /** Dịch chuỗi kỳ so sánh để nằm cùng trục X với kỳ hiện tại. */
    protected function alignCompare(array $previousSeries, int $length): array
    {
        $values = array_values($previousSeries);

        return array_slice(array_pad($values, $length, null), 0, $length);
    }

    protected function empty(string $message = 'Chưa có dữ liệu trong khoảng thời gian này.'): array
    {
        return ['kind' => 'empty', 'message' => $message];
    }
}
