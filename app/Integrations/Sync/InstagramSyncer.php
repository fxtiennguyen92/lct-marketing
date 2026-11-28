<?php

namespace App\Integrations\Sync;

use App\Integrations\IntegrationException;
use App\Integrations\Meta\MetaApi;
use App\Models\DataSource;
use App\Models\SocialPost;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Facades\DB;

class InstagramSyncer implements Syncer
{
    public function __construct(private MetaApi $meta) {}

    public function latestAvailableDate(): CarbonImmutable
    {
        return CarbonImmutable::today();
    }

    public function sync(DataSource $source, CarbonImmutable $from, CarbonImmutable $to, MetricWriter $writer, array &$warnings): int
    {
        $cfg = config('integrations.instagram');
        $token = $source->page_token;
        $igId = $source->external_id;
        $rows = 0;

        // Instagram trả số liệu tài khoản dạng tổng (total_value) cho một khoảng,
        // nên gọi từng ngày để có chuỗi theo ngày.
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $d = CarbonImmutable::parse($day);
            try {
                $res = $this->meta->get("/{$igId}/insights", [
                    'metric' => implode(',', $cfg['account_metrics']),
                    'period' => 'day',
                    'metric_type' => 'total_value',
                    'since' => $d->timestamp,
                    'until' => $d->addDay()->timestamp,
                    'access_token' => $token,
                ]);
                $rows += $writer->writeMetrics($source, (function () use ($res, $d) {
                    foreach ($res['data'] ?? [] as $s) {
                        yield ['date' => $d->format('Y-m-d'), 'metric' => $s['name'], 'value' => (float) ($s['total_value']['value'] ?? 0)];
                    }
                })());
            } catch (IntegrationException $e) {
                if ($e->needsReauth) {
                    throw $e;
                }
                $warnings[] = "IG {$d->format('Y-m-d')}: {$e->getMessage()}";
                break; // thường là lỗi metric, không cần thử tiếp từng ngày
            }
        }

        // Số người theo dõi hiện tại: ảnh chụp cho hôm nay
        $profile = $this->meta->get("/{$igId}", ['fields' => 'followers_count,media_count,username', 'access_token' => $token]);
        $rows += $writer->writeMetrics($source, [[
            'date' => CarbonImmutable::today()->format('Y-m-d'),
            'metric' => 'followers_count',
            'value' => (float) ($profile['followers_count'] ?? 0),
        ]]);

        return $rows + $this->syncMedia($source, $from, $cfg, $warnings);
    }

    private function syncMedia(DataSource $source, CarbonImmutable $from, array $cfg, array &$warnings): int
    {
        $token = $source->page_token;
        $trackSince = CarbonImmutable::today()->subDays($cfg['post_tracking_days']);
        $since = $from->min($trackSince);
        $today = CarbonImmutable::today()->format('Y-m-d');
        $rows = 0;

        $media = $this->meta->paginate("/{$source->external_id}/media", [
            'fields' => 'id,caption,media_type,media_product_type,permalink,thumbnail_url,media_url,timestamp,like_count,comments_count',
            'limit' => 50,
            'access_token' => $token,
        ], maxPages: 10);

        foreach ($media as $m) {
            $published = CarbonImmutable::parse($m['timestamp']);
            if ($published->lt($since)) {
                break; // media trả về theo thứ tự mới → cũ
            }

            $post = SocialPost::updateOrCreate(
                ['data_source_id' => $source->id, 'external_id' => $m['id']],
                [
                    'type' => strtolower($m['media_product_type'] ?? $m['media_type'] ?? ''),
                    'message' => $m['caption'] ?? null,
                    'permalink' => $m['permalink'] ?? null,
                    'thumbnail_url' => $m['thumbnail_url'] ?? ($m['media_type'] === 'IMAGE' || $m['media_type'] === 'CAROUSEL_ALBUM' ? ($m['media_url'] ?? null) : null),
                    'published_at' => $published,
                ]
            );

            $v = ['views' => 0, 'reach' => 0, 'saved' => 0, 'shares' => 0];
            try {
                $ins = $this->meta->get("/{$m['id']}/insights", ['metric' => implode(',', $cfg['media_metrics']), 'access_token' => $token]);
                foreach ($ins['data'] ?? [] as $s) {
                    $v[$s['name']] = (int) ($s['values'][0]['value'] ?? $s['total_value']['value'] ?? 0);
                }
            } catch (IntegrationException $e) {
                if ($e->needsReauth) {
                    throw $e;
                }
                $warnings[] = "IG media insights {$m['id']}: {$e->getMessage()}";
            }

            DB::table('social_post_metrics_daily')->upsert([[
                'social_post_id' => $post->id,
                'date' => $today,
                'views' => $v['views'],
                'reach' => $v['reach'],
                'reactions' => (int) ($m['like_count'] ?? 0),
                'comments' => (int) ($m['comments_count'] ?? 0),
                'shares' => $v['shares'],
                'saves' => $v['saved'],
                'clicks' => 0,
                'fetched_at' => now(),
            ]], ['social_post_id', 'date'], ['views', 'reach', 'reactions', 'comments', 'shares', 'saves', 'fetched_at']);
            $rows++;
        }

        return $rows;
    }
}
