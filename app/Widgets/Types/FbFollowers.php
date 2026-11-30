<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Widgets\BaseWidget;
use App\Widgets\Detail\DetailTables;

class FbFollowers extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Facebook);
        if (! $this->metrics->hasData($src, $range)) {
            return $this->empty();
        }

        $follows = $this->metrics->series($src, 'page_daily_follows_unique', $range);
        $unfollows = $this->metrics->series($src, 'page_daily_unfollows_unique', $range);
        $net = array_map(fn ($a, $b) => ($a === null && $b === null) ? null : ($a ?? 0) - ($b ?? 0), $follows, $unfollows);

        return [
            'kind' => 'line',
            'x' => $range->dates(),
            'series' => [
                ['name' => 'Theo dõi mới', 'data' => array_values($follows), 'type' => 'bar', 'axis' => 0, 'tone' => 'success', 'soft' => true],
                ['name' => 'Bỏ theo dõi', 'data' => array_map(fn ($v) => $v === null ? null : -$v, array_values($unfollows)), 'type' => 'bar', 'axis' => 0, 'tone' => 'danger', 'soft' => true],
                // Cột xanh/đỏ nhạt, đường tăng ròng màu chữ chính để nổi bật trên cột
                ['name' => 'Tăng ròng', 'data' => array_values($net), 'type' => 'line', 'axis' => 0, 'tone' => 'ink'],
            ],
            'stacked' => true,
            'axes' => [['format' => 'number']],
            'summary' => [
                ['label' => 'Tổng theo dõi', 'value' => $this->metrics->last($src, 'page_follows', $range), 'format' => 'number'],
                ['label' => 'Tăng ròng', 'value' => array_sum(array_filter($net)), 'format' => 'signed'],
            ],
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Facebook);
        $daily = $this->daily($src, ['follows' => 'page_daily_follows_unique', 'unfollows' => 'page_daily_unfollows_unique', 'total' => 'page_follows'], $range);
        foreach ($daily as &$d) {
            $d['net'] = ($d['follows'] ?? 0) - ($d['unfollows'] ?? 0);
        }
        unset($d);

        return [DetailTables::byDate('Người theo dõi theo thời gian', [
            ['key' => 'follows', 'label' => 'Theo dõi mới', 'format' => 'number'],
            ['key' => 'unfollows', 'label' => 'Bỏ theo dõi', 'format' => 'number'],
            ['key' => 'net', 'label' => 'Tăng ròng', 'format' => 'signed'],
            ['key' => 'total', 'label' => 'Tổng người theo dõi', 'format' => 'number', 'agg' => 'last'],
        ], $daily, $range->group)];
    }
}
