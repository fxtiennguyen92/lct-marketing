<?php

namespace App\Modules\Radar\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\Radar\Models\Idea;
use App\Modules\Radar\Models\Plan;
use App\Modules\Radar\Models\Profile;
use App\Modules\Radar\Models\Score;
use App\Modules\Radar\Support\AiClient;
use App\Modules\Radar\Support\Prompts;
use App\Modules\Radar\Support\RadarAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Radar của công ty đang chọn: trend dành cho công ty, ý tưởng, kế hoạch tháng. */
class CompanyRadarController extends Controller
{
    /** /radar → trang đầu tiên của nhóm Radar. */
    public function show()
    {
        return redirect()->route('radar.company.trends');
    }

    public function trends(Request $request, Company $company)
    {
        $this->authorizeView($request, $company);

        $scores = Score::with('trend.industry:id,name')->where('company_id', $company->id)->where('rule_pass', true)
            ->whereHas('trend', fn ($q) => $q->where('is_hidden', false))
            ->whereIn('status', $request->boolean('all') ? array_keys(Score::STATUSES) : ['new', 'used'])
            ->orderByDesc('final_score')->limit(50)->get();

        return view('radar::company.trends', $this->common($company) + ['scores' => $scores]);
    }

    public function ideas(Request $request, Company $company)
    {
        $this->authorizeView($request, $company);
        $status = $request->input('status');

        $ideas = Idea::with('trend:id,label,stage,post_before')->where('company_id', $company->id)
            ->when($status, fn ($q) => $q->where('status', $status), fn ($q) => $q->where('status', '!=', 'skipped'))
            ->latest()->paginate(20)->withQueryString();

        return view('radar::company.ideas', $this->common($company) + [
            'ideas' => $ideas,
            'status' => $status,
            'canRewrite' => AiClient::configured(),
        ]);
    }

    public function plans(Request $request, Company $company)
    {
        $this->authorizeView($request, $company);

        return view('radar::company.plans', $this->common($company) + [
            'plan' => Plan::where('company_id', $company->id)->whereDate('month', now()->startOfMonth())->first(),
            'nextPlan' => Plan::where('company_id', $company->id)->whereDate('month', now()->addMonthNoOverflow()->startOfMonth())->first(),
            'older' => Plan::where('company_id', $company->id)->whereDate('month', '<', now()->startOfMonth())->orderByDesc('month')->limit(6)->get(['id', 'month']),
        ]);
    }

    private function common(Company $company): array
    {
        return [
            'company' => $company,
            'enabled' => RadarAccess::companyHasModule($company),
        ];
    }

    public function feedback(Request $request, Company $company, Score $score)
    {
        $this->authorizeView($request, $company);
        abort_unless($score->company_id === $company->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Score::STATUSES))]]);
        $score->update(['status' => $data['status'], 'feedback_by' => $request->user()->id, 'feedback_at' => now()]);

        return $request->wantsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Đã ghi nhận phản hồi.');
    }

    public function ideaStatus(Request $request, Company $company, Idea $idea)
    {
        $this->authorizeView($request, $company);
        abort_unless($idea->company_id === $company->id, 404);
        $data = $request->validate(['status' => ['required', Rule::in(['draft', 'used', 'skipped'])]]);
        $idea->update($data);

        return $request->wantsJson() ? response()->json(['ok' => true]) : back()->with('status', 'Đã cập nhật ý tưởng.');
    }

    /** Viết lại một ý tưởng: gọi Claude trực tiếp, lưu thành ý tưởng mới (giữ bản cũ). */
    public function rewrite(Request $request, Company $company, Idea $idea, AiClient $ai)
    {
        $this->authorizeView($request, $company);
        abort_unless($idea->company_id === $company->id, 404);
        $data = $request->validate(['instruction' => ['nullable', 'string', 'max:500']]);

        $profile = Profile::with('industry')->where('company_id', $company->id)->first()?->describe() ?? [];
        $profile = ['company' => $company->name] + $profile;
        $idea->load('trend.industry');

        @set_time_limit(150);
        try {
            $result = $ai->structured('idea_rewrite', 'writer', Prompts::SYSTEM, Prompts::rewritePrompt($profile, $idea, $data['instruction'] ?? null),
                'y_tuong', Prompts::ideasSchema(), $company->id, 4000);
        } catch (RuntimeException $e) {
            return $request->wantsJson()
                ? response()->json(['ok' => false, 'message' => $e->getMessage()], 422)
                : back()->withErrors(['ai' => $e->getMessage()]);
        }

        $new = collect($result['ideas'] ?? [])->first();
        if (! $new) {
            return back()->withErrors(['ai' => 'AI không trả về ý tưởng nào.']);
        }
        $created = Idea::create([
            'external_key' => 'web:'.Str::uuid(),
            'company_id' => $company->id,
            'trend_id' => $idea->trend_id,
            'plan_id' => $idea->plan_id,
            'title' => mb_substr($new['title'], 0, 255),
            'format' => $new['format'] ?? null,
            'channel' => $new['channel'] ?? null,
            'hook' => $new['hook'] ?? null,
            'script' => $new['script'] ?? null,
            'caption' => $new['caption'] ?? null,
            'hashtags' => $new['hashtags'] ?? [],
            'post_before' => $idea->post_before,
            'origin' => 'web',
        ]);

        return $request->wantsJson()
            ? response()->json(['ok' => true, 'idea' => $created])
            : back()->with('status', 'Đã tạo phiên bản mới của ý tưởng.');
    }

    private function authorizeView(Request $request, Company $company): void
    {
        abort_unless(RadarAccess::canViewCompany($request->user(), $company), 403, 'Radar chưa được bật cho công ty này.');
    }
}
