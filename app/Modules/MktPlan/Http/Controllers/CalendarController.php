<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Http\Controllers\Concerns\ResolvesPlan;
use App\Modules\MktPlan\Models\Campaign;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Models\Post;
use App\Modules\MktPlan\Support\AiClient;
use App\Modules\MktPlan\Support\CalendarBuilder;
use App\Modules\MktPlan\Support\CompanySignals;
use App\Modules\MktPlan\Support\ContentWriter;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Lịch nội dung theo tháng (xem dạng lịch hoặc danh sách). Tạo lịch một tháng gồm 3 bước, giao diện gọi lần lượt:
 *   build  code rải bài (CalendarBuilder) + AI đặt chủ đề cho cả tháng
 *   draft  AI viết nháp theo lô (gọi lặp lại đến khi hết bài chưa có nội dung)
 */
class CalendarController extends Controller
{
    use ResolvesPlan;

    private const DRAFT_BATCH = 4;

    public function show(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $month = $this->month($plan, $request->query('month'));
        $posts = $plan->posts()->whereDate('month', $month->toDateString())->with('campaign')->get();
        $comments = $plan->comments()->where('target_type', 'post')->whereNull('resolved_at')->get()->countBy('target_id');

        return view('mktplan::plans.calendar', [
            'company' => $company,
            'plan' => $plan,
            'month' => $month,
            'posts' => $posts,
            'check' => CalendarBuilder::check($posts),
            'cadence' => CalendarBuilder::cadence($plan),
            'openComments' => $comments,
            'monthsWithPosts' => $plan->posts()->reorder()->selectRaw('month, count(*) as n')->groupBy('month')->pluck('n', 'month')
                ->mapWithKeys(fn ($n, $m) => [CarbonImmutable::parse($m)->format('Y-m') => $n]),
            'aiReady' => AiClient::configured(),
            'view' => $request->query('view') === 'list' ? 'list' : 'grid',
        ]);
    }

    public function cadence(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $rules = [];
        foreach (array_keys(CalendarBuilder::defaultCadence($plan)) as $c) {
            $rules["cadence.{$c}"] = ['required', 'integer', 'min:0', 'max:'.($c === 'blog' ? 20 : 14)];
        }
        $data = $request->validate($rules);
        $gen = $plan->generation ?? [];
        $gen['cadence'] = array_map('intval', $data['cadence'] ?? []);
        $plan->update(['generation' => $gen]);

        return back()->with('status', 'Đã lưu nhịp đăng. Tạo lại lịch tháng để áp dụng.');
    }

    /** Bước 1: rải bài cho tháng + AI đặt chủ đề. */
    public function build(Request $request, Company $company, Plan $plan, CalendarBuilder $builder, ContentWriter $writer)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $month = $this->month($plan, $request->input('month'));
        @set_time_limit(150);
        try {
            AiClient::ensureReady();
            $posts = $builder->build($plan, $month, CompanySignals::for($company)->facebook());
            $writer->topics($plan, $posts, $request->user()->id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'posts' => $posts->count(), 'remaining' => $this->remaining($plan, $month)]);
    }

    /** Bước 2: viết nháp cho lô bài tiếp theo chưa có nội dung. */
    public function draft(Request $request, Company $company, Plan $plan, ContentWriter $writer)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $month = $this->month($plan, $request->input('month'));
        $todo = $plan->posts()->whereDate('month', $month->toDateString())->whereNotNull('title')->whereNull('body')->orderBy('publish_at')->get();
        // Bài blog dài: viết riêng từng bài
        $batch = $todo->first()?->channel === 'blog' ? $todo->take(1) : $todo->where('channel', '!=', 'blog')->take(self::DRAFT_BATCH);
        if ($batch->isEmpty()) {
            return response()->json(['ok' => true, 'remaining' => 0]);
        }
        @set_time_limit(180);
        try {
            $writer->draft($plan, $batch->values(), $request->user()->id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        // AI bỏ sót bài nào thì đánh dấu để không lặp vô hạn
        $missed = $batch->filter(fn ($p) => blank($p->fresh()->body));
        if ($missed->count() === $batch->count()) {
            return response()->json(['message' => 'AI không viết được lô bài này. Hãy thử lại.'], 422);
        }

        return response()->json(['ok' => true, 'remaining' => $this->remaining($plan, $month)]);
    }

    public function csv(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $month = $request->query('month') ? $this->month($plan, $request->query('month')) : null;
        $posts = $plan->posts()->when($month, fn ($q) => $q->whereDate('month', $month->toDateString()))->with('campaign')->get();
        $name = 'lich-noi-dung-'.Str::slug($company->name).($month ? '-'.$month->format('Y-m') : '').'.csv';

        return response()->streamDownload(function () use ($posts) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM để Excel đọc đúng tiếng Việt
            fputcsv($out, ['Ngày', 'Giờ', 'Kênh', 'Định dạng', 'Loại bài', 'Phễu', 'Trụ cột', 'Chiến dịch', 'Chủ đề', 'Nội dung', 'Hashtag', 'CTA', 'Hình ảnh', 'Trạng thái duyệt']);
            foreach ($posts as $p) {
                fputcsv($out, [
                    $p->publish_at->format('d/m/Y'), $p->publish_at->format('H:i'),
                    Post::CHANNELS[$p->channel]['label'] ?? $p->channel, Post::FORMATS[$p->format]['label'] ?? $p->format,
                    Post::MIX[$p->mix] ?? $p->mix, strtoupper($p->funnel), $p->pillar, $p->campaign?->name,
                    $p->title, $p->body, $p->hashtags, $p->cta, $p->visual_brief,
                    Campaign::REVIEW[$p->review_status]['label'] ?? $p->review_status,
                ]);
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function remaining(Plan $plan, CarbonImmutable $month): int
    {
        return $plan->posts()->whereDate('month', $month->toDateString())->whereNotNull('title')->whereNull('body')->count();
    }

    private function month(Plan $plan, ?string $ym): CarbonImmutable
    {
        $m = $ym && preg_match('/^\d{4}-\d{2}$/', $ym) ? CarbonImmutable::createFromFormat('Y-m-d', $ym.'-01')->startOfDay() : null;
        if (! $m || $m < $plan->start_month || $m > $plan->endMonth()) {
            $now = now()->toImmutable()->startOfMonth();
            $m = $now >= $plan->start_month && $now <= $plan->endMonth() ? $now : $plan->start_month;
        }

        return $m;
    }
}
