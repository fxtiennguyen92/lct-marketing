<?php

namespace App\Integrations\Sync;

use App\Integrations\IntegrationException;
use App\Integrations\Meta\MetaApi;
use App\Models\DataSource;
use App\Models\SocialPost;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class FacebookSyncer implements Syncer
{
    public function __construct(private MetaApi $meta) {}

    public function latestAvailableDate(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    public function sync(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings): int
    {
        $cfg = config('integrations.facebook');
        $token = $source->page_token;
        $rows = 0;

        // Page Insights: tối đa ~90 ngày mỗi lần gọi
        for ($start = $from; $start->lte($to); $start = $start->addDays(90)) {
            $end = $start->addDays(89)->min($to);
            foreach ($cfg['page_metrics'] as $metric) {
                try {
                    $rows += $writer->writeMetrics($source, $this->insights($source->external_id, $metric, $start, $end, $token));
                } catch (IntegrationException $e) {
                    if ($e->needsReauth) {
                        throw $e;
                    }
                    $warnings[] = "FB {$metric}: {$e->getMessage()}";
                }
            }

            // Tách lượt xem: tự nhiên / từ quảng cáo, và từ người theo dõi / chưa theo dõi
            foreach (['is_from_ads', 'is_from_followers'] as $breakdown) {
                try {
                    $rows += $writer->writeMetrics($source, $this->insights($source->external_id, 'page_media_view', $start, $end, $token, $breakdown));
                } catch (IntegrationException $e) {
                    $warnings[] = "FB page_media_view ({$breakdown}): {$e->getMessage()}";
                }
            }
        }

        $video60 = [];
        $rows += $this->syncPosts($source, $from, $to, $cfg, $warnings, $video60);

        // Lượt xem ≥ 1 phút theo ngày (cộng từ các video), ghi như một chỉ số của Page
        if ($video60 !== []) {
            $rows += $writer->writeMetrics($source, (function () use ($from, $to, $video60) {
                for ($d = $from; $d->lte($to); $d = $d->addDay()) {
                    $date = $d->format('Y-m-d');
                    yield ['date' => $date, 'metric' => 'fb_video_views_60s', 'value' => $video60[$date] ?? 0];
                }
            })());
        }

        return $rows;
    }

    private function insights(string $pageId, string $metric, CarbonImmutable $from, CarbonImmutable $to, string $token, ?string $breakdown = null): \Generator
    {
        $res = $this->meta->get("/{$pageId}/insights", array_filter([
            'metric' => $metric,
            'period' => 'day',
            'since' => $from->format('Y-m-d'),
            // until là mốc kết thúc (không bao gồm) → cộng 1 ngày
            'until' => $to->addDay()->format('Y-m-d'),
            'breakdown' => $breakdown,
            'access_token' => $token,
        ]));

        foreach ($res['data'] ?? [] as $series) {
            foreach ($series['values'] ?? [] as $v) {
                // end_time là thời điểm kết thúc ngày → ngày của số liệu là ngày trước đó
                $date = CarbonImmutable::parse($v['end_time'])->subDay()->format('Y-m-d');
                $value = $v['value'] ?? 0;
                if ($breakdown !== null && array_key_exists($breakdown, $v)) {
                    // Dạng hiện tại: mỗi nhóm một dòng {"value": 115, "is_from_followers": "1"}
                    yield ['date' => $date, 'metric' => $series['name'], 'value' => (float) $value, 'dimension' => $breakdown, 'dimension_value' => $this->normalizeKey((string) $v[$breakdown])];
                } elseif (is_array($value)) {
                    // Dạng cũ: gộp trong một dòng {"value": {"true": 115, "false": 320}}
                    foreach ($value as $key => $n) {
                        yield ['date' => $date, 'metric' => $series['name'], 'value' => (float) $n, 'dimension' => $breakdown ?? 'breakdown', 'dimension_value' => $this->normalizeKey((string) $key)];
                    }
                } elseif ($breakdown === null) {
                    yield ['date' => $date, 'metric' => $series['name'], 'value' => (float) $value];
                }
            }
        }
    }

    private function normalizeKey(string $key): string
    {
        return match (strtolower($key)) {
            'true', '1', 'paid', 'is_from_ads', 'followers', 'follower', 'is_from_followers' => '1',
            'false', '0', 'organic', 'unpaid', 'non_followers', 'non-followers', 'nonfollowers' => '0',
            default => $key,
        };
    }

    /**
     * @param  array<string, float>  $video60  ngày → tổng lượt xem ≥ 1 phút của các video (điền vào khi có video)
     */
    private function syncPosts(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, array $cfg, array &$warnings, array &$video60): int
    {
        $token = $source->page_token;
        $trackSince = CarbonImmutable::today()->subDays($cfg['post_tracking_days']);
        // Lấy bài từ đầu khoảng đồng bộ hoặc trong cửa sổ theo dõi, chọn mốc sớm hơn
        $since = $from->min($trackSince);
        $today = CarbonImmutable::today()->format('Y-m-d');
        $rows = 0;

        $posts = $this->meta->paginate("/{$source->external_id}/posts", [
            'fields' => 'id,message,created_time,permalink_url,full_picture,status_type,shares,reactions.summary(total_count).limit(0),comments.summary(total_count).limit(0)',
            'since' => $since->timestamp,
            'limit' => 50,
            'access_token' => $token,
        ]);

        foreach ($posts as $p) {
            $post = SocialPost::updateOrCreate(
                ['data_source_id' => $source->id, 'external_id' => $p['id']],
                [
                    'type' => $p['status_type'] ?? null,
                    'message' => $p['message'] ?? null,
                    'permalink' => $p['permalink_url'] ?? null,
                    'thumbnail_url' => $p['full_picture'] ?? null,
                    'published_at' => CarbonImmutable::parse($p['created_time']),
                ]
            );

            // Bài đã quá cửa sổ theo dõi và đã có ảnh chụp thì bỏ qua
            if ($post->published_at->lt($trackSince) && $post->dailyMetrics()->exists()) {
                continue;
            }

            $m = ['views' => 0, 'reach' => 0, 'clicks' => 0];
            try {
                $ins = $this->meta->get("/{$p['id']}/insights", ['metric' => implode(',', $cfg['post_metrics']), 'access_token' => $token]);
                foreach ($ins['data'] ?? [] as $s) {
                    $val = $s['values'][0]['value'] ?? 0;
                    $val = is_array($val) ? array_sum($val) : $val;
                    match ($s['name']) {
                        'post_media_view' => $m['views'] = (int) $val,
                        'post_total_media_view_unique' => $m['reach'] = (int) $val,
                        'post_clicks' => $m['clicks'] = (int) $val,
                        default => null,
                    };
                }
            } catch (IntegrationException $e) {
                if ($e->needsReauth) {
                    throw $e;
                }
                $warnings[] = "FB post insights {$p['id']}: {$e->getMessage()}";
            }

            // Lượt xem của bài tách người đã theo dõi / chưa theo dõi
            $split = ['1' => null, '0' => null];
            try {
                $res = $this->meta->get("/{$p['id']}/insights", ['metric' => 'post_media_view', 'breakdown' => 'is_from_followers', 'access_token' => $token]);
                foreach ($res['data'][0]['values'] ?? [] as $v) {
                    if (array_key_exists('is_from_followers', $v)) {
                        // Dạng hiện tại: [{"value": 20, "is_from_followers": "1"}, {"value": 13, "is_from_followers": "0"}]
                        $k = $this->normalizeKey((string) $v['is_from_followers']);
                        $split[$k] = ($split[$k] ?? 0) + (int) ($v['value'] ?? 0);
                    } elseif (is_array($v['value'] ?? null)) {
                        // Dạng cũ: {"value": {"true": 20, "false": 13}}
                        foreach ($v['value'] as $key => $n) {
                            $split[$this->normalizeKey((string) $key)] = (int) $n;
                        }
                    }
                }
            } catch (IntegrationException $e) {
                if ($e->needsReauth) {
                    throw $e;
                }
                $warnings[] = "FB post followers {$p['id']}: {$e->getMessage()}";
            }

            if ($this->isVideo($p)) {
                $this->collectVideo60s($p['id'], CarbonImmutable::parse($post->published_at)->startOfDay()->max($from), $to, $token, $cfg, $warnings, $video60);
            }

            DB::table('social_post_metrics_daily')->upsert([[
                'social_post_id' => $post->id,
                'date' => $today,
                'views' => $m['views'],
                'views_followers' => $split['1'] ?? ($split['0'] !== null ? 0 : null),
                'views_non_followers' => $split['0'] ?? ($split['1'] !== null ? 0 : null),
                'reach' => $m['reach'],
                'clicks' => $m['clicks'],
                'reactions' => (int) ($p['reactions']['summary']['total_count'] ?? 0),
                'comments' => (int) ($p['comments']['summary']['total_count'] ?? 0),
                'shares' => (int) ($p['shares']['count'] ?? 0),
                'saves' => 0,
                'fetched_at' => now(),
            ]], ['social_post_id', 'date'], ['views', 'views_followers', 'views_non_followers', 'reach', 'clicks', 'reactions', 'comments', 'shares', 'fetched_at']);
            $rows++;
        }

        return $rows;
    }

    private function isVideo(array $post): bool
    {
        $type = (string) ($post['status_type'] ?? '');
        $url = (string) ($post['permalink_url'] ?? '');

        return str_contains($type, 'video') || str_contains($url, '/videos/') || str_contains($url, '/reel/');
    }

    /** Lượt xem ≥ 1 phút theo ngày của một video (chỉ tính video dài từ 60 giây). */
    private function collectVideo60s(string $postId, CarbonImmutable $from, CarbonImmutable $to, string $token, array $cfg, array &$warnings, array &$video60): void
    {
        if ($from->gt($to)) {
            return;
        }
        try {
            $res = $this->meta->get("/{$postId}/insights", [
                'metric' => $cfg['video_60s_metric'],
                'period' => 'day',
                'since' => $from->format('Y-m-d'),
                'until' => $to->addDay()->format('Y-m-d'),
                'access_token' => $token,
            ]);
            foreach ($res['data'] ?? [] as $series) {
                foreach ($series['values'] ?? [] as $v) {
                    $date = CarbonImmutable::parse($v['end_time'])->subDay()->format('Y-m-d');
                    $val = $v['value'] ?? 0;
                    $video60[$date] = ($video60[$date] ?? 0) + (float) (is_array($val) ? array_sum($val) : $val);
                }
            }
        } catch (IntegrationException $e) {
            if ($e->needsReauth) {
                throw $e;
            }
            $warnings[] = "FB video 60s {$postId}: {$e->getMessage()}";
        }
    }
}
