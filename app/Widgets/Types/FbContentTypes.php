<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\PostMetrics;
use App\Widgets\BaseWidget;

/**
 * Lượt xem theo loại nội dung (Reels, video, ảnh, liên kết, bài chữ…).
 * Meta không có breakdown này ở cấp Page qua API, nên tính từ các bài đăng trong kỳ
 * với số liệu mới nhất của từng bài.
 */
class FbContentTypes extends BaseWidget
{
    public const TYPES = [
        'reel' => 'Reels',
        'video' => 'Video',
        'photo' => 'Ảnh',
        'link' => 'Liên kết, chia sẻ',
        'text' => 'Bài chữ',
        'event' => 'Sự kiện',
        'other' => 'Khác',
    ];

    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $groups = $this->groups($company, $range);
        if (! $groups) {
            return $this->empty('Chưa có bài đăng nào trong kỳ.');
        }

        $posts = array_sum(array_column($groups, 'posts'));
        $views = array_sum(array_column($groups, 'views'));
        $best = collect($groups)->filter(fn ($g) => $g['posts'] > 0)->sortByDesc('avg_views')->first();

        return [
            'kind' => 'bar',
            'horizontal' => true,
            'format' => 'number',
            'label_width' => 130,
            'categories' => array_map(fn ($g) => "{$g['label']} ({$g['posts']} bài)", $groups),
            'series' => $this->hasSplit($groups)
                // Mỗi cột chia 2 màu: lượt xem từ người đã theo dõi và người chưa theo dõi
                ? [
                    ['name' => 'Người đã theo dõi', 'data' => array_column($groups, 'views_followers'), 'stack' => 'views'],
                    ['name' => 'Người chưa theo dõi', 'data' => array_column($groups, 'views_non_followers'), 'stack' => 'views', 'tone' => 'neutral', 'soft' => true],
                    ...($this->hasUnsplit($groups) ? [['name' => 'Chưa tách được', 'data' => array_column($groups, 'views_unknown'), 'stack' => 'views', 'tone' => 'muted']] : []),
                ]
                : [['name' => 'Lượt xem', 'data' => array_column($groups, 'views')]],
            'summary' => [
                ['label' => 'Bài đăng', 'value' => $posts, 'format' => 'number'],
                ['label' => 'Lượt xem TB mỗi bài', 'value' => $posts ? $views / $posts : null, 'format' => 'number'],
                ['label' => 'Hiệu quả nhất: '.$best['label'], 'value' => $best['avg_views'], 'format' => 'number'],
            ],
            'note' => 'Tính trên các bài đăng trong kỳ, theo số liệu mới nhất của từng bài. Mỗi cột chia lượt xem từ người đã theo dõi và chưa theo dõi Page. "Hiệu quả nhất" là loại có lượt xem trung bình mỗi bài cao nhất.',
        ];
    }

    public function detail(Company $company, DateRange $range, array $settings = []): array
    {
        $groups = $this->groups($company, $range);
        $total = array_sum(array_column($groups, 'views'));

        return [[
            'title' => 'Lượt xem theo loại nội dung',
            'columns' => [
                ['key' => 'label', 'label' => 'Loại nội dung', 'format' => 'text'],
                ['key' => 'posts', 'label' => 'Số bài', 'format' => 'number', 'align' => 'right'],
                ['key' => 'views', 'label' => 'Lượt xem', 'format' => 'number', 'align' => 'right'],
                ['key' => 'views_followers', 'label' => 'Từ người đã theo dõi', 'format' => 'number', 'align' => 'right'],
                ['key' => 'views_non_followers', 'label' => 'Từ người chưa theo dõi', 'format' => 'number', 'align' => 'right'],
                ['key' => 'non_follower_share', 'label' => '% chưa theo dõi', 'format' => 'percent', 'align' => 'right'],
                ['key' => 'share', 'label' => 'Tỷ trọng lượt xem', 'format' => 'percent', 'align' => 'right', 'hidden' => true],
                ['key' => 'avg_views', 'label' => 'Lượt xem TB mỗi bài', 'format' => 'number', 'align' => 'right'],
                ['key' => 'reach', 'label' => 'Người xem', 'format' => 'number', 'align' => 'right', 'hidden' => true],
                ['key' => 'interactions', 'label' => 'Tương tác', 'format' => 'number', 'align' => 'right'],
                ['key' => 'rate', 'label' => 'Tương tác / lượt xem', 'format' => 'percent', 'align' => 'right'],
            ],
            'rows' => array_map(fn ($g) => $g + ['share' => $total > 0 ? round($g['views'] / $total, 4) : null], $groups),
        ]];
    }

    /** Gộp bài đăng theo loại, sắp theo tổng lượt xem giảm dần. */
    private function groups(Company $company, DateRange $range): array
    {
        $src = $this->source($company, Provider::Facebook);
        if (! $src) {
            return [];
        }

        $acc = [];
        foreach (app(PostMetrics::class)->latest($src, $range) as $p) {
            $type = self::classify($p['type'], $p['permalink']);
            $acc[$type] ??= ['type' => $type, 'label' => self::TYPES[$type], 'posts' => 0, 'views' => 0,
                'views_followers' => 0, 'views_non_followers' => 0, 'views_unknown' => 0, 'reach' => 0, 'interactions' => 0];
            $acc[$type]['posts']++;
            $acc[$type]['views'] += $p['views'];
            if ($p['views_followers'] !== null || $p['views_non_followers'] !== null) {
                $acc[$type]['views_followers'] += (int) $p['views_followers'];
                $acc[$type]['views_non_followers'] += (int) $p['views_non_followers'];
            } else {
                // Bài đồng bộ trước khi có số liệu tách người theo dõi
                $acc[$type]['views_unknown'] += $p['views'];
            }
            $acc[$type]['reach'] += $p['reach'];
            $acc[$type]['interactions'] += $p['interactions'];
        }

        $groups = array_map(fn ($g) => $g + [
            'avg_views' => $g['posts'] ? round($g['views'] / $g['posts']) : null,
            'rate' => $g['views'] > 0 ? round($g['interactions'] / $g['views'], 4) : null,
            'non_follower_share' => ($g['views_followers'] + $g['views_non_followers']) > 0
                ? round($g['views_non_followers'] / ($g['views_followers'] + $g['views_non_followers']), 4) : null,
        ], array_values($acc));
        usort($groups, fn ($a, $b) => $b['views'] <=> $a['views']);

        return $groups;
    }

    private function hasSplit(array $groups): bool
    {
        return array_sum(array_column($groups, 'views_followers')) + array_sum(array_column($groups, 'views_non_followers')) > 0;
    }

    private function hasUnsplit(array $groups): bool
    {
        return array_sum(array_column($groups, 'views_unknown')) > 0;
    }

    /** status_type của Graph API (added_video, added_photos, shared_story…) → nhóm hiển thị. */
    public static function classify(?string $type, ?string $permalink = null): string
    {
        $t = strtolower((string) $type);
        $url = (string) $permalink;

        return match (true) {
            str_contains($t, 'reel') || str_contains($url, '/reel/') => 'reel',
            str_contains($t, 'video') || str_contains($url, '/videos/') => 'video',
            str_contains($t, 'photo') => 'photo',
            str_contains($t, 'link') || str_contains($t, 'shared') => 'link',
            str_contains($t, 'event') => 'event',
            $t === '' || str_contains($t, 'status') || str_contains($t, 'note') || $t === 'text' => 'text',
            default => 'other',
        };
    }
}
