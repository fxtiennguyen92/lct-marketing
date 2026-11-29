<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Widgets\BaseWidget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GscBrandSplit extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Gsc);
        $keywords = array_filter(array_map(fn ($k) => Str::lower(Str::ascii(trim($k))), $company->brand_keywords ?? []));
        if (! $keywords) {
            return $this->empty('Chưa khai báo từ khóa thương hiệu cho công ty này (Quản trị → Công ty).');
        }

        $rows = DB::table('gsc_queries_daily')
            ->where('data_source_id', $src->id)
            ->whereBetween('date', [$range->fromString(), $range->toString()])
            ->select('date', 'query', 'clicks')
            ->cursor();

        $brand = array_fill_keys($range->dates(), 0);
        $other = $brand;
        foreach ($rows as $r) {
            $date = substr((string) $r->date, 0, 10);
            $q = Str::lower(Str::ascii($r->query));
            $isBrand = Str::contains($q, $keywords);
            $isBrand ? $brand[$date] += $r->clicks : $other[$date] += $r->clicks;
        }

        if (! array_sum($brand) && ! array_sum($other)) {
            return $this->empty();
        }

        return [
            'kind' => 'line',
            'stacked' => true,
            'x' => $range->dates(),
            'series' => [
                ['name' => 'Không thương hiệu', 'data' => array_values($other), 'type' => 'bar', 'axis' => 0],
                ['name' => 'Thương hiệu', 'data' => array_values($brand), 'type' => 'bar', 'axis' => 0],
            ],
            'axes' => [['format' => 'number']],
            'summary' => [
                ['label' => 'Thương hiệu', 'value' => array_sum($brand), 'format' => 'number'],
                ['label' => 'Không thương hiệu', 'value' => array_sum($other), 'format' => 'number'],
            ],
            'note' => 'Tính trên các truy vấn GSC trả về (một phần truy vấn bị Google ẩn).',
        ];
    }
}
