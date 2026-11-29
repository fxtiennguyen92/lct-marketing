<?php

namespace App\Widgets;

use App\Enums\Provider;
use App\Models\Company;
use App\Models\DataSource;
use App\Support\DateRange;
use App\Support\MetricRepository;
use App\Widgets\Detail\DetailTables;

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

    /**
     * Bảng dữ liệu đầy đủ cho trang chi tiết và file Excel.
     * Mặc định suy ra từ dữ liệu biểu đồ; widget có thể ghi đè để đưa thêm chỉ số.
     *
     * @return list<array{title: string, columns: list<array>, rows: list<array>, date_key?: string}>
     */
    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        return DetailTables::fromPayload($this->data($company, $range, ['detail' => true] + $settings), $range->group);
    }

    /**
     * Số liệu theo ngày của nhiều metric, dạng [Y-m-d => [khoá => giá trị]].
     *
     * @param  array<string, string|array{0: string, 1: string, 2: string}>  $map  khoá cột => metric, hoặc [metric, dimension, giá trị dimension]
     */
    protected function daily(DataSource $source, array $map, DateRange $range): array
    {
        $out = array_fill_keys($range->dates(), []);
        foreach ($map as $key => $metric) {
            $series = is_array($metric)
                ? $this->metrics->series($source, $metric[0], $range, $metric[1], $metric[2])
                : $this->metrics->series($source, $metric, $range);
            foreach ($series as $date => $v) {
                $out[$date][$key] = $v;
            }
        }

        // Bỏ những ngày không có số liệu nào (chưa đồng bộ hoặc nguồn chưa có dữ liệu)
        return array_filter($out, fn ($row) => count(array_filter($row, fn ($v) => $v !== null)) > 0);
    }

    /** Số dòng tối đa: dashboard hiện gọn, trang chi tiết lấy hết. */
    protected function limit(array $settings, int $dashboard): int
    {
        return ($settings['detail'] ?? false) ? PHP_INT_MAX : $dashboard;
    }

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
