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

        $summary = [
            ['label' => 'Lượt xem', 'value' => $views, 'format' => 'number', 'delta' => $prev ? M::delta($views, $this->metrics->sum($src, 'page_media_view', $prev)) : null],
            ['label' => 'Tương tác', 'value' => $eng, 'format' => 'number', 'delta' => $prev ? M::delta($eng, $this->metrics->sum($src, 'page_post_engagements', $prev)) : null],
            ['label' => 'Tương tác / lượt xem', 'value' => M::safeDiv($eng, $views), 'format' => 'percent'],
        ];

        // Video: chỉ hiện khi đã có số liệu (Page không có video hoặc chưa đồng bộ chỉ số mới thì bỏ qua)
        if ($this->metrics->has($src, 'page_video_views', $range)) {
            $v3 = $this->metrics->sum($src, 'page_video_views', $range);
            $summary[] = ['label' => 'Xem video ≥ 3 giây', 'value' => $v3, 'format' => 'number', 'delta' => $prev ? M::delta($v3, $this->metrics->sum($src, 'page_video_views', $prev)) : null];
            if ($this->metrics->has($src, 'fb_video_views_60s', $range)) {
                $v60 = $this->metrics->sum($src, 'fb_video_views_60s', $range);
                $summary[] = ['label' => 'Xem video ≥ 1 phút', 'value' => $v60, 'format' => 'number', 'delta' => $prev ? M::delta($v60, $this->metrics->sum($src, 'fb_video_views_60s', $prev)) : null];
            }
            $summary[] = ['label' => 'Thời gian xem TB', 'value' => $this->avgWatchSeconds($src, $range), 'format' => 'duration'];
        }

        return [
            'kind' => 'line',
            'x' => $range->dates(),
            'series' => $series,
            'axes' => [['format' => 'number']],
            'annotations' => $this->annotations($company, $range),
            'summary' => $summary,
            'note' => 'Meta thay "impressions" bằng "views" từ 15/11/2025, số liệu trước mốc này không so trực tiếp được.'
                .' Lượt xem ≥ 1 phút chỉ tính video dài từ 60 giây; thời gian xem TB tính trên mỗi lượt xem ≥ 3 giây.',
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
            'video_3s' => 'page_video_views',
            'video_60s' => 'fb_video_views_60s',
            'view_time_ms' => 'page_video_view_time',
        ], $range);
        // Đổi tổng thời gian xem sang giây để tính trung bình mỗi lượt xem video
        foreach ($daily as &$row) {
            $row['view_time'] = isset($row['view_time_ms']) ? $row['view_time_ms'] / 1000 : null;
        }
        unset($row);

        return [DetailTables::byDate('Lượt xem Facebook theo thời gian', [
            ['key' => 'views', 'label' => 'Lượt xem', 'format' => 'number'],
            ['key' => 'organic', 'label' => 'Lượt xem tự nhiên', 'format' => 'number'],
            ['key' => 'paid', 'label' => 'Lượt xem từ quảng cáo', 'format' => 'number'],
            ['key' => 'viewers', 'label' => 'Người xem', 'format' => 'number'],
            ['key' => 'engagements', 'label' => 'Tương tác', 'format' => 'number'],
            ['key' => 'rate', 'label' => 'Tương tác / lượt xem', 'format' => 'percent', 'agg' => 'ratio', 'num' => 'engagements', 'den' => 'views'],
            ['key' => 'video_3s', 'label' => 'Xem video ≥ 3 giây', 'format' => 'number'],
            ['key' => 'video_60s', 'label' => 'Xem video ≥ 1 phút', 'format' => 'number'],
            ['key' => 'view_time', 'label' => 'Tổng thời gian xem video', 'format' => 'duration', 'hidden' => true],
            ['key' => 'avg_watch', 'label' => 'Thời gian xem TB', 'format' => 'duration', 'agg' => 'ratio', 'num' => 'view_time', 'den' => 'video_3s'],
        ], $daily, $range->group)];
    }

    /** Thời gian xem trung bình (giây) = tổng thời gian xem video / lượt xem ≥ 3 giây. */
    private function avgWatchSeconds($src, DateRange $range): ?float
    {
        $views = $this->metrics->sum($src, 'page_video_views', $range);

        return $views > 0 ? $this->metrics->sum($src, 'page_video_view_time', $range) / 1000 / $views : null;
    }
}
