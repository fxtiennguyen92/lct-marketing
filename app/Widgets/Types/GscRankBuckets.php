<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\GscQueries;
use App\Widgets\BaseWidget;

class GscRankBuckets extends BaseWidget
{
    private const BUCKETS = ['Top 3' => [0, 3.49], '4–10' => [3.5, 10.49], '11–20' => [10.5, 20.49], '21–50' => [20.5, 50.49]];

    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Gsc);
        $gsc = app(GscQueries::class);
        $cur = $gsc->aggregate($src, $range);
        if (! $cur) {
            return $this->empty();
        }

        $series = [['name' => 'Kỳ này', 'data' => $this->count($cur)]];
        if ($prev = $range->previous()) {
            $series[] = ['name' => 'Kỳ trước', 'data' => $this->count($gsc->aggregate($src, $prev)), 'compare' => true];
        }

        return [
            'kind' => 'bar',
            'format' => 'number',
            'categories' => array_keys(self::BUCKETS),
            'series' => $series,
            'note' => 'Số truy vấn có vị trí trung bình nằm trong từng nhóm.',
        ];
    }

    private function count(array $queries): array
    {
        $out = array_fill_keys(array_keys(self::BUCKETS), 0);
        foreach ($queries as $q) {
            foreach (self::BUCKETS as $label => [$min, $max]) {
                if ($q['position'] >= $min && $q['position'] <= $max) {
                    $out[$label]++;
                    break;
                }
            }
        }

        return array_values($out);
    }
}
