<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Widgets\BaseWidget;
use App\Widgets\Detail\DetailTables;

class FbViews extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Facebook);
        if (! $this->metrics->hasData($src, $range)) {
            return $this->empty();
        }

        $prev = $range->previous();
        $organic = $this->metrics->series($src, 'page_media_view', $range, 'is_from_ads', '0');
        $paid = $this->metrics->series($src, 'page_media_view', $range, 'is_from_ads', '1');
        $hasSplit = array_filter($organic) || array_filter($paid);

        $series = $hasSplit
            ? [
                ['name' => 'Lượt xem tự nhiên', 'data' => array_values($organic), 'type' => 'bar', 'axis' => 0, 'stack' => 'views'],
                ['name' => 'Lượt xem từ quảng cáo', 'data' => array_values($paid), 'type' => 'bar', 'axis' => 0, 'stack' => 'views', 'muted' => true],
            ]
            : [['name' => 'Lượt xem', 'data' => array_values($this->metrics->series($src, 'page_media_view', $range)), 'type' => 'bar', 'axis' => 0]];

        $series[] = ['name' => 'Người xem', 'data' => array_values($this->metrics->series($src, 'page_total_media_view_unique', $range)), 'type' => 'line', 'axis' => 0];
        if ($prev) {
            $series[] = ['name' => 'Lượt xem (kỳ trước)', 'data' => $this->alignCompare($this->metrics->series($src, 'page_media_view', $prev), $range->days()), 'type' => 'line', 'axis' => 0, 'compare' => true];
        }

        $views = $this->metrics->sum($src, 'page_media_view', $range);
        $eng = $this->metrics->sum($src, 'page_post_engagements', $range);

        return [
            'kind' => 'line',
            'x' => $range->dates(),
            'series' => $series,
            'axes' => [['format' => 'number']],
            'annotations' => $this->annotations($company, $range),
            'summary' => [
                ['label' => 'Lượt xem', 'value' => $views, 'format' => 'number', 'delta' => $prev ? M::delta($views, $this->metrics->sum($src, 'page_media_view', $prev)) : null],
                ['label' => 'Tương tác', 'value' => $eng, 'format' => 'number', 'delta' => $prev ? M::delta($eng, $this->metrics->sum($src, 'page_post_engagements', $prev)) : null],
                ['label' => 'Tương tác / lượt xem', 'value' => M::safeDiv($eng, $views), 'format' => 'percent'],
            ],
            'note' => 'Meta thay "impressions" bằng "views" từ 15/11/2025, số liệu trước mốc này không so trực tiếp được.',
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Facebook);
        $daily = $this->daily($src, [
            'views' => 'page_media_view',
            'organic' => ['page_media_view', 'is_from_ads', '0'],
            'paid' => ['page_media_view', 'is_from_ads', '1'],
            'viewers' => 'page_total_media_view_unique',
            'engagements' => 'page_post_engagements',
        ], $range);

        return [DetailTables::byDate('Lượt xem Facebook theo thời gian', [
            ['key' => 'views', 'label' => 'Lượt xem', 'format' => 'number'],
            ['key' => 'organic', 'label' => 'Lượt xem tự nhiên', 'format' => 'number'],
            ['key' => 'paid', 'label' => 'Lượt xem từ quảng cáo', 'format' => 'number'],
            ['key' => 'viewers', 'label' => 'Người xem', 'format' => 'number'],
            ['key' => 'engagements', 'label' => 'Tương tác', 'format' => 'number'],
            ['key' => 'rate', 'label' => 'Tương tác / lượt xem', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'engagements', 'den' => 'views'],
        ], $daily, $range->group)];
    }
}
