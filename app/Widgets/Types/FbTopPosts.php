<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\PostMetrics;
use App\Widgets\BaseWidget;

class FbTopPosts extends BaseWidget
{
    public function data(Company $company, DateRange $range, array $settings = []): array
    {
        $src = $this->source($company, Provider::Facebook);
        $posts = app(PostMetrics::class)->latest($src, $range);
        if (! $posts) {
            return $this->empty('Không có bài đăng nào trong khoảng thời gian này.');
        }

        usort($posts, fn ($a, $b) => $b['interactions'] <=> $a['interactions']);

        return [
            'kind' => 'posts',
            'items' => array_slice($posts, 0, $this->limit($settings, 8)),
            'metrics' => [
                ['key' => 'views', 'label' => 'Lượt xem', 'format' => 'number'],
                ['key' => 'interactions', 'label' => 'Tương tác', 'format' => 'number'],
                ['key' => 'rate', 'label' => 'Tỷ lệ', 'format' => 'percent'],
            ],
        ];
    }
}
