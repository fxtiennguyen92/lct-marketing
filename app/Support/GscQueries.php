<?php

namespace App\Support;

use App\Models\DataSource;
use Illuminate\Support\Facades\DB;

class GscQueries
{
    /**
     * Gộp số liệu theo truy vấn trong khoảng thời gian.
     * Vị trí trung bình = trung bình có trọng số theo lượt hiển thị (cách GSC tính).
     *
     * @return array<string, array{clicks: int, impressions: int, ctr: float, position: float}>
     */
    public function aggregate(DataSource $source, DateRange $range): array
    {
        $rows = DB::table('gsc_queries_daily')
            ->where('data_source_id', $source->id)
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->selectRaw('query, SUM(clicks) as clicks, SUM(impressions) as impressions, SUM(position * impressions) as pos_weight')
            ->groupBy('query_hash', 'query')
            ->get();

        $out = [];
        foreach ($rows as $r) {
            $imp = (int) $r->impressions;
            $out[$r->query] = [
                'clicks' => (int) $r->clicks,
                'impressions' => $imp,
                'ctr' => $imp > 0 ? $r->clicks / $imp : 0.0,
                'position' => $imp > 0 ? round($r->pos_weight / $imp, 1) : 0.0,
            ];
        }

        return $out;
    }

    /**
     * CTR kỳ vọng theo vị trí (đường cong tham khảo phổ biến, dùng để ước lượng
     * lượt nhấp tiềm năng — không phải số liệu chính thức của Google).
     */
    public static function expectedCtr(float $position): float
    {
        $curve = [1 => 0.28, 2 => 0.155, 3 => 0.11, 4 => 0.08, 5 => 0.06, 6 => 0.045, 7 => 0.035, 8 => 0.03, 9 => 0.025, 10 => 0.022];
        $p = max(1, (int) round($position));

        return $curve[$p] ?? 0.01;
    }
}
