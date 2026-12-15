<?php

namespace App\Modules\MktPlan\Models;

use Illuminate\Database\Eloquent\Model;

/** Benchmark quảng cáo theo kênh × mục tiêu (× ngành). Tiền tính bằng VND, CTR theo %. */
class AdBenchmark extends Model
{
    public const METRICS = ['cpm' => 'CPM (1.000 lượt hiển thị)', 'cpc' => 'CPC (mỗi click)', 'cpl' => 'CPL (mỗi lead)'];

    public const LEVELS = ['low' => 'Thấp', 'mid' => 'Trung bình', 'high' => 'Cao'];

    protected $table = 'mkt_ad_benchmarks';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['checked_at' => 'date', 'ctr' => 'float'];
    }

    public function isFilled(): bool
    {
        foreach (array_keys(self::METRICS) as $m) {
            if ($this->{"{$m}_mid"} !== null) {
                return true;
            }
        }

        return false;
    }
}
