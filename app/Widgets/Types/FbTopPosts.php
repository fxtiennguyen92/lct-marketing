<?php

namespace App\Widgets\Types;

use App\Enums\Provider;
use App\Models\Company;
use App\Support\DateRange;
use App\Support\PostMetrics;
use App\Widgets\BaseWidget;
use Carbon\CarbonImmutable;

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

    public function detailChart(Company $company, DateRange $range, array $settings = []): array
    {
        $data = $this->data($company, $range, ['detail' => true] + $settings);
        if ($data['kind'] !== 'posts') {
            return $data;
        }

        $label = function (array $p) {
            $date = $p['published_at'] ? CarbonImmutable::parse($p['published_at'])->format('d/m') : '';
            $text = trim(preg_replace('/\s+/u', ' ', (string) $p['message'])) ?: '(không có nội dung)';

            return trim($date.' · '.mb_strimwidth($text, 0, 48, '…'), ' ·');
        };

        return $this->topBars($data['items'], $label, ['interactions' => 'Tương tác'], extra: ['note' => '10 bài đăng nhiều tương tác nhất.']);
    }
}
