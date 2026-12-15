<?php

namespace App\Modules\MktPlan\Support;

use App\Enums\Provider;
use App\Models\Company;
use App\Models\DataSource;
use App\Models\GscQueryDaily;
use App\Models\MetricDaily;
use App\Models\SocialPost;
use Illuminate\Support\Collection;

/**
 * Số liệu thật của công ty từ các nguồn đã kết nối, dùng làm căn cứ cho brief, kế hoạch và lịch đăng:
 *  - Facebook: nhịp đăng, giờ/ngày đăng có tương tác tốt, định dạng, bài nổi bật (90 ngày)
 *  - Search Console: từ khoá có hiển thị (chủ đề cho blog)
 *  - Mức hiện tại (baseline) cho KPI: người theo dõi, reach TB mỗi bài, phiên GA4, click tìm kiếm (30 ngày)
 * Nguồn nào chưa kết nối thì bỏ qua.
 */
class CompanySignals
{
    public function __construct(private Company $company) {}

    public static function for(Company $company): self
    {
        return new self($company);
    }

    private function sources(Provider $provider): Collection
    {
        return DataSource::where('company_id', $this->company->id)->where('provider', $provider->value)->get();
    }

    /**
     * @return array{posts: int, per_week: float, best_hours: list<int>, best_days: list<string>, formats: array<string, int>, top_posts: list<string>}|null
     */
    public function facebook(): ?array
    {
        $ids = $this->sources(Provider::Facebook)->pluck('id');
        if ($ids->isEmpty()) {
            return null;
        }
        $posts = SocialPost::whereIn('data_source_id', $ids)->where('published_at', '>=', now()->subDays(90))
            ->withSum('dailyMetrics as reach_sum', 'reach')
            ->withSum('dailyMetrics as reactions_sum', 'reactions')
            ->withSum('dailyMetrics as comments_sum', 'comments')
            ->withSum('dailyMetrics as shares_sum', 'shares')
            ->get();
        if ($posts->isEmpty()) {
            return null;
        }

        $tz = config('app.timezone');
        $engagement = fn ($p) => (int) $p->reactions_sum + 2 * (int) $p->comments_sum + 3 * (int) $p->shares_sum;
        $rank = function (Collection $groups) use ($engagement) {
            return $groups->filter(fn ($g) => $g->count() >= 2)
                ->map(fn ($g) => $g->avg($engagement))
                ->sortDesc()->keys()->take(3)->values()->all();
        };
        $days = ['Chủ nhật', 'Thứ 2', 'Thứ 3', 'Thứ 4', 'Thứ 5', 'Thứ 6', 'Thứ 7'];

        return [
            'posts' => $posts->count(),
            'per_week' => round($posts->count() / (90 / 7), 1),
            'best_hours' => array_map('intval', $rank($posts->groupBy(fn ($p) => (int) $p->published_at->timezone($tz)->format('G')))),
            'best_days' => array_map(fn ($d) => $days[$d], $rank($posts->groupBy(fn ($p) => (int) $p->published_at->timezone($tz)->format('w')))),
            'formats' => $posts->countBy(fn ($p) => $p->type ?: 'khác')->sortDesc()->all(),
            'top_posts' => $posts->sortByDesc($engagement)->take(5)
                ->map(fn ($p) => mb_strimwidth(preg_replace('/\s+/u', ' ', (string) $p->message), 0, 160, '…'))
                ->filter()->values()->all(),
        ];
    }

    /** Từ khoá Search Console có hiển thị nhiều nhất (90 ngày). @return list<array{query: string, impressions: int, clicks: int, position: float}> */
    public function searchQueries(int $limit = 25): array
    {
        $ids = $this->sources(Provider::Gsc)->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }

        return GscQueryDaily::whereIn('data_source_id', $ids)->where('date', '>=', now()->subDays(90)->toDateString())
            ->selectRaw('query, SUM(impressions) as imp, SUM(clicks) as clk, AVG(position) as pos')
            ->groupBy('query')->orderByDesc('imp')->limit($limit)->get()
            ->map(fn ($r) => ['query' => $r->query, 'impressions' => (int) $r->imp, 'clicks' => (int) $r->clk, 'position' => round((float) $r->pos, 1)])
            ->all();
    }

    /**
     * Mức hiện tại cho KPI (30 ngày gần nhất). Chỉ trả về chỉ số có dữ liệu.
     *
     * @return array<string, array{channel: string, metric: string, value: float}>
     */
    public function baselines(): array
    {
        $from = now()->subDays(30)->toDateString();
        $out = [];

        $fb = $this->sources(Provider::Facebook)->pluck('id');
        if ($fb->isNotEmpty()) {
            $followers = MetricDaily::whereIn('data_source_id', $fb)->where('metric', 'page_follows')->where('dimension', '')
                ->orderByDesc('date')->value('value');
            if ($followers !== null) {
                $out['fb_followers'] = ['channel' => 'facebook', 'metric' => 'Người theo dõi fanpage', 'value' => (float) $followers];
            }
            $reach = SocialPost::whereIn('data_source_id', $fb)->where('published_at', '>=', now()->subDays(30))
                ->withSum('dailyMetrics as reach_sum', 'reach')->get()->avg('reach_sum');
            if ($reach !== null) {
                $out['fb_reach_per_post'] = ['channel' => 'facebook', 'metric' => 'Reach trung bình mỗi bài', 'value' => round((float) $reach)];
            }
        }

        $ga = $this->sources(Provider::Ga4)->pluck('id');
        if ($ga->isNotEmpty()) {
            $sessions = MetricDaily::whereIn('data_source_id', $ga)->where('metric', 'sessions')->where('dimension', '')->where('date', '>=', $from)->sum('value');
            if ($sessions > 0) {
                $out['web_sessions'] = ['channel' => 'blog', 'metric' => 'Phiên truy cập website / 30 ngày', 'value' => (float) $sessions];
            }
        }

        $gsc = $this->sources(Provider::Gsc)->pluck('id');
        if ($gsc->isNotEmpty()) {
            $clicks = GscQueryDaily::whereIn('data_source_id', $gsc)->where('date', '>=', $from)->sum('clicks');
            if ($clicks > 0) {
                $out['search_clicks'] = ['channel' => 'blog', 'metric' => 'Click từ Google tìm kiếm / 30 ngày', 'value' => (float) $clicks];
            }
        }

        return $out;
    }

    /** Tóm tắt bằng chữ cho prompt. */
    public function text(bool $withQueries = true): string
    {
        $lines = [];
        if ($fb = $this->facebook()) {
            $lines[] = "- Facebook (90 ngày): {$fb['posts']} bài, khoảng {$fb['per_week']} bài/tuần.";
            if ($fb['best_hours']) {
                $lines[] = '- Giờ đăng có tương tác tốt: '.implode(', ', array_map(fn ($h) => "{$h}h", $fb['best_hours'])).'.';
            }
            if ($fb['best_days']) {
                $lines[] = '- Ngày đăng có tương tác tốt: '.implode(', ', $fb['best_days']).'.';
            }
            if ($fb['top_posts']) {
                $lines[] = '- Bài nổi bật: '.implode(' || ', $fb['top_posts']);
            }
        }
        foreach ($this->baselines() as $b) {
            $lines[] = "- {$b['metric']}: ".number_format($b['value'], 0, ',', '.');
        }
        if ($withQueries && ($q = $this->searchQueries(15))) {
            $lines[] = '- Từ khoá Google đang có hiển thị: '.implode(', ', array_map(fn ($r) => $r['query'], $q));
        }

        return $lines ? implode("\n", $lines) : '- Chưa có số liệu từ các nguồn đã kết nối.';
    }
}
