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

            // Tách lượt xem tự nhiên / từ quảng cáo
            try {
                $rows += $writer->writeMetrics($source, $this->insights($source->external_id, 'page_media_view', $start, $end, $token, 'is_from_ads'));
            } catch (IntegrationException $e) {
                $warnings[] = "FB page_media_view (is_from_ads): {$e->getMessage()}";
            }
        }

        $rows += $this->syncPosts($source, $from, $cfg, $warnings);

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
                if (is_array($value)) {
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
            'true', '1', 'paid', 'is_from_ads' => '1',
            'false', '0', 'organic', 'unpaid' => '0',
            default => $key,
        };
    }

    private function syncPosts(DataSource $source, CarbonImmutable $from, array $cfg, array &$warnings): int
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

            DB::table('social_post_metrics_daily')->upsert([[
                'social_post_id' => $post->id,
                'date' => $today,
                'views' => $m['views'],
                'reach' => $m['reach'],
                'clicks' => $m['clicks'],
                'reactions' => (int) ($p['reactions']['summary']['total_count'] ?? 0),
                'comments' => (int) ($p['comments']['summary']['total_count'] ?? 0),
                'shares' => (int) ($p['shares']['count'] ?? 0),
                'saves' => 0,
                'fetched_at' => now(),
            ]], ['social_post_id', 'date'], ['views', 'reach', 'clicks', 'reactions', 'comments', 'shares', 'fetched_at']);
            $rows++;
        }

        return $rows;
    }
}
