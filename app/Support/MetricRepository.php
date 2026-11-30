<?php

namespace App\Support;

use App\Models\DataSource;
use Illuminate\Support\Facades\DB;

/**
 * Đọc số liệu đã lưu trong metrics_daily.
 */
class MetricRepository
{
    /**
     * Chuỗi theo ngày, đủ mọi ngày trong khoảng (ngày thiếu = null).
     *
     * @return array<string, float|null>
     */
    public function series(DataSource $source, string $metric, DateRange $range, string $dimension = '', ?string $dimensionValue = null): array
    {
        $query = DB::table('metrics_daily')
            ->where('data_source_id', $source->id)
            ->where('metric', $metric)
            ->where('dimension', $dimension)
            ->whereBetween('date', [$range->fromString(), $range->toString()]);

        if ($dimensionValue !== null) {
            $query->where('dimension_hash', md5($dimensionValue));
        }

        $rows = $query->selectRaw('date, SUM(value) as v')->groupBy('date')->pluck('v', 'date');

        $out = [];
        foreach ($range->dates() as $date) {
            $out[$date] = isset($rows[$date]) ? (float) $rows[$date] : null;
        }

        return $out;
    }

    public function sum(DataSource $source, string $metric, DateRange $range, string $dimension = ''): float
    {
        return (float) DB::table('metrics_daily')
            ->where('data_source_id', $source->id)
            ->where('metric', $metric)
            ->where('dimension', $dimension)
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->sum('value');
    }

    /** Giá trị của ngày cuối cùng có dữ liệu (dùng cho chỉ số luỹ kế như tổng người theo dõi). */
    public function last(DataSource $source, string $metric, DateRange $range): ?float
    {
        $v = DB::table('metrics_daily')
            ->where('data_source_id', $source->id)
            ->where('metric', $metric)
            ->where('dimension', '')
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->orderByDesc('date')
            ->value('value');

        return $v === null ? null : (float) $v;
    }

    /** Chỉ số này có số liệu trong kỳ không (phân biệt "0" với "chưa có dữ liệu"). */
    public function has(DataSource $source, string $metric, DateRange $range, string $dimension = ''): bool
    {
        return DB::table('metrics_daily')
            ->where('data_source_id', $source->id)
            ->where('metric', $metric)
            ->where('dimension', $dimension)
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->exists();
    }

    public function hasData(DataSource $source, DateRange $range): bool
    {
        return DB::table('metrics_daily')
            ->where('data_source_id', $source->id)
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->exists();
    }

    /**
     * Tổng các metric theo từng giá trị của một chiều phân tích.
     *
     * @param  list<string>  $metrics
     * @return array<string, array<string, float>> [dimension_value => [metric => value]]
     */
    public function breakdown(DataSource $source, string $dimension, array $metrics, DateRange $range): array
    {
        $rows = DB::table('metrics_daily')
            ->where('data_source_id', $source->id)
            ->where('dimension', $dimension)
            ->whereIn('metric', $metrics)
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->selectRaw('dimension_value, metric, SUM(value) as v')
            ->groupBy('dimension_value', 'metric')
            ->get();

        $out = [];
        foreach ($rows as $row) {
            $out[$row->dimension_value][$row->metric] = (float) $row->v;
        }

        return $out;
    }

    /** % thay đổi, null nếu không so sánh được. */
    public static function delta(?float $current, ?float $previous): ?float
    {
        if ($current === null || $previous === null || abs($previous) < 1e-9) {
            return null;
        }

        return round(($current - $previous) / abs($previous) * 100, 1);
    }

    public static function safeDiv(float $a, float $b): ?float
    {
        return abs($b) < 1e-9 ? null : $a / $b;
    }
}
