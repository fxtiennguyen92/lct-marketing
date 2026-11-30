<?php

namespace App\Support;

use App\Models\DataSource;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class PostMetrics
{
    /**
     * Bài đăng trong khoảng thời gian, kèm ảnh chụp chỉ số mới nhất của mỗi bài.
     */
    public function latest(DataSource $source, DateRange $range): array
    {
        $latest = DB::table('social_post_metrics_daily')
            ->selectRaw('social_post_id, MAX(date) as d')
            ->groupBy('social_post_id');

        $rows = DB::table('social_posts as p')
            ->leftJoinSub($latest, 'l', 'l.social_post_id', '=', 'p.id')
            ->leftJoin('social_post_metrics_daily as m', function ($j) {
                $j->on('m.social_post_id', '=', 'p.id')->on('m.date', '=', 'l.d');
            })
            ->where('p.data_source_id', $source->id)
            ->whereBetween('p.published_at', [$range->from->startOfDay(), $range->to->endOfDay()])
            ->orderByDesc('p.published_at')
            ->limit(500)
            ->get(['p.id', 'p.type', 'p.message', 'p.permalink', 'p.thumbnail_url', 'p.published_at',
                'm.views', 'm.views_followers', 'm.views_non_followers', 'm.reach', 'm.reactions', 'm.comments', 'm.shares', 'm.clicks', 'm.saves']);

        return $rows->map(function ($r) {
            $interactions = (int) $r->reactions + (int) $r->comments + (int) $r->shares + (int) $r->saves;
            $base = (int) ($r->reach ?: $r->views);

            return [
                'id' => $r->id,
                'type' => $r->type,
                'message' => $r->message ? mb_strimwidth($r->message, 0, 160, '…') : null,
                'permalink' => $r->permalink,
                'thumbnail' => $r->thumbnail_url,
                'published_at' => $r->published_at ? CarbonImmutable::parse($r->published_at)->toIso8601String() : null,
                'views' => (int) $r->views,
                'views_followers' => $r->views_followers !== null ? (int) $r->views_followers : null,
                'views_non_followers' => $r->views_non_followers !== null ? (int) $r->views_non_followers : null,
                'reach' => (int) $r->reach,
                'reactions' => (int) $r->reactions,
                'comments' => (int) $r->comments,
                'shares' => (int) $r->shares,
                'clicks' => (int) $r->clicks,
                'interactions' => $interactions,
                'rate' => $base > 0 ? round($interactions / $base, 4) : null,
            ];
        })->all();
    }
}
