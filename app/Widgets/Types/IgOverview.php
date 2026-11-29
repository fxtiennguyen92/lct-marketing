<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\MetricRepository as M;
use App\Support\PostMetrics;
use App\Widgets\BaseWidget;
use App\Widgets\Detail\DetailTables;

class IgOverview extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Instagram);
        if (! $this->metrics->hasData($src, $range)) {
            return $this->empty();
        }

        $prev = $range->previous();
        $kpi = function (string $metric, string $label, string $format = 'number', bool $last = false) use ($src, $range, $prev) {
            $cur = $last ? $this->metrics->last($src, $metric, $range) : $this->metrics->sum($src, $metric, $range);
            $old = $prev ? ($last ? $this->metrics->last($src, $metric, $prev) : $this->metrics->sum($src, $metric, $prev)) : null;

            return ['label' => $label, 'value' => $cur, 'format' => $format, 'delta' => M::delta($cur, $old), 'delta_unit' => '%', 'source' => 'instagram',
                'spark' => $last ? [] : array_values($this->metrics->series($src, $metric, $range))];
        };

        $posts = app(PostMetrics::class)->latest($src, $range);
        usort($posts, fn ($a, $b) => $b['interactions'] <=> $a['interactions']);

        return [
            'kind' => 'composite',
            'parts' => [
                ['kind' => 'kpis', 'items' => [
                    $kpi('views', 'Lượt xem'),
                    $kpi('reach', 'Tiếp cận'),
                    $kpi('followers_count', 'Người theo dõi', 'number', true),
                    $kpi('profile_views', 'Xem trang cá nhân'),
                    $kpi('total_interactions', 'Tương tác'),
                ]],
                [
                    'kind' => 'line',
                    'x' => $range->dates(),
                    'series' => [
                        ['name' => 'Lượt xem', 'data' => array_values($this->metrics->series($src, 'views', $range)), 'type' => 'line', 'axis' => 0],
                        ['name' => 'Tiếp cận', 'data' => array_values($this->metrics->series($src, 'reach', $range)), 'type' => 'line', 'axis' => 0, 'muted' => true],
                    ],
                    'axes' => [['format' => 'number']],
                    'annotations' => $this->annotations($company, $range),
                ],
                [
                    'kind' => 'posts',
                    'items' => array_slice($posts, 0, $this->limit($settings, 4)),
                    'metrics' => [
                        ['key' => 'views', 'label' => 'Lượt xem', 'format' => 'number'],
                        ['key' => 'interactions', 'label' => 'Tương tác', 'format' => 'number'],
                    ],
                ],
            ],
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Instagram);
        $daily = $this->daily($src, [
            'views' => 'views', 'reach' => 'reach', 'profile_views' => 'profile_views',
            'interactions' => 'total_interactions', 'followers' => 'followers_count',
        ], $range);
        $posts = DetailTables::fromPayload($this->data($company, $range, ['detail' => true] + $settings)['parts'][2] ?? [], $range->group);

        return [DetailTables::byDate('Instagram theo thời gian', [
            ['key' => 'views', 'label' => 'Lượt xem', 'format' => 'number'],
            ['key' => 'reach', 'label' => 'Tiếp cận', 'format' => 'number'],
            ['key' => 'profile_views', 'label' => 'Xem trang cá nhân', 'format' => 'number'],
            ['key' => 'interactions', 'label' => 'Tương tác', 'format' => 'number'],
            ['key' => 'followers', 'label' => 'Người theo dõi', 'format' => 'number', 'agg' => 'last'],
        ], $daily, $range->group), ...$posts];
    }
}
