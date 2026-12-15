<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Http\Controllers\Concerns\ResolvesPlan;
use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Support\AiClient;
use App\Modules\MktPlan\Support\Completeness;
use App\Modules\MktPlan\Support\CostCalculator;
use App\Modules\MktPlan\Support\PlanGenerator;
use App\Modules\MktPlan\Support\Prompt;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Kế hoạch dài hạn: danh sách, tạo (độ dài 1–12 tháng, tháng bắt đầu, Định hướng / Có KPI, ngân sách Cố định / Ước tính),
 * chạy từng bước AI, xem và sửa các phần SOSTAC, KPI, ngân sách.
 */
class PlanController extends Controller
{
    use ResolvesPlan;

    public function index(Request $request, Company $company)
    {
        $plans = Plan::where('company_id', $company->id)
            ->when(! $request->user()->isStaff(), fn ($q) => $q->where('status', '!=', 'draft'))
            ->withCount(['campaigns', 'posts'])->latest()->get();
        $brief = Brief::where('company_id', $company->id)->with('personas')->first();

        return view('mktplan::plans.index', ['company' => $company, 'plans' => $plans, 'completeness' => Completeness::of($brief)]);
    }

    public function create(Company $company)
    {
        $brief = Brief::where('company_id', $company->id)->with('personas')->first();

        return view('mktplan::plans.create', [
            'company' => $company,
            'brief' => $brief,
            'completeness' => Completeness::of($brief),
            'aiReady' => AiClient::configured(),
            'defaultStart' => now()->addMonth()->startOfMonth(),
        ]);
    }

    public function store(Request $request, Company $company)
    {
        $cfg = config('mktplan.plan_months');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'start_month' => ['required', 'date_format:Y-m'],
            'months' => ['required', 'integer', 'min:'.$cfg['min'], 'max:'.$cfg['max']],
            'mode' => ['required', Rule::in(array_keys(Plan::MODES))],
            'budget_mode' => ['required', Rule::in(array_keys(Plan::BUDGET_MODES))],
            'monthly_budget' => ['nullable', 'required_if:budget_mode,fixed', 'integer', 'min:0', 'max:100000000000'],
        ], [], ['title' => 'tên kế hoạch', 'start_month' => 'tháng bắt đầu', 'months' => 'số tháng', 'monthly_budget' => 'ngân sách tháng']);

        $brief = Brief::where('company_id', $company->id)->with('personas')->first();
        if (! $brief?->channels || $brief->personas->isEmpty()) {
            return back()->withInput()->withErrors(['brief' => 'Brief cần có ít nhất 1 kênh và 1 persona trước khi tạo kế hoạch.']);
        }

        $plan = Plan::create([
            'company_id' => $company->id,
            'title' => trim($data['title']),
            'start_month' => CarbonImmutable::createFromFormat('Y-m-d', $data['start_month'].'-01')->toDateString(),
            'months' => (int) $data['months'],
            'mode' => $data['mode'],
            'budget_mode' => $data['budget_mode'],
            'monthly_budget' => $data['budget_mode'] === 'fixed' ? (int) $data['monthly_budget'] : null,
            'brief_snapshot' => Prompt::snapshot($brief),
            'sections' => [],
            'created_by' => $request->user()->id,
        ]);

        return redirect()->route('mktplan.plans.show', [$plan, 'generate' => 1]);
    }

    public function show(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);

        return view('mktplan::plans.show', [
            'company' => $company,
            'plan' => $plan,
            'nextStep' => PlanGenerator::nextStep($plan),
            'aiReady' => AiClient::configured(),
            'cost' => (new CostCalculator)->for($plan),
        ]);
    }

    /** Chạy một bước tạo bằng AI (giao diện gọi lần lượt từng bước). */
    public function step(Request $request, Company $company, Plan $plan, string $step, PlanGenerator $generator)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        abort_unless(isset(PlanGenerator::STEPS[$step]), 404);
        @set_time_limit(150);
        try {
            $generator->run($plan, $step, $request->user()->id);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'next' => PlanGenerator::nextStep($plan->fresh())]);
    }

    /** Tạo lại từ đầu (xoá kết quả AI các bước; brief chụp lại bản mới nhất). */
    public function regenerate(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $brief = Brief::where('company_id', $company->id)->with('personas')->first();
        $plan->update(['generation' => null, 'brief_snapshot' => $brief ? Prompt::snapshot($brief) : $plan->brief_snapshot]);

        return redirect()->route('mktplan.plans.show', [$plan, 'generate' => 1]);
    }

    public function update(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $cfg = config('mktplan.plan_months');
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'months' => ['required', 'integer', 'min:'.$cfg['min'], 'max:'.$cfg['max']],
            'mode' => ['required', Rule::in(array_keys(Plan::MODES))],
            'budget_mode' => ['required', Rule::in(array_keys(Plan::BUDGET_MODES))],
            'monthly_budget' => ['nullable', 'required_if:budget_mode,fixed', 'integer', 'min:0', 'max:100000000000'],
        ], [], ['months' => 'số tháng', 'monthly_budget' => 'ngân sách tháng']);
        $data['monthly_budget'] = $data['budget_mode'] === 'fixed' ? (int) $data['monthly_budget'] : null;
        $plan->update($data);
        // Rút ngắn thì bỏ bài của các tháng nằm ngoài kế hoạch
        $plan->posts()->whereDate('month', '>', $plan->endMonth()->toDateString())->delete();

        return back()->with('status', 'Đã lưu thiết lập kế hoạch.');
    }

    public function sections(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $rules = [];
        foreach (array_keys(Plan::SECTIONS) as $k) {
            $rules["sections.{$k}"] = ['nullable', 'string', 'max:10000'];
        }
        foreach ($plan->brief_snapshot['channels'] ?? [] as $c) {
            $rules["channel_roles.{$c}"] = ['nullable', 'string', 'max:1000'];
        }
        $data = $request->validate($rules);
        $plan->update([
            'sections' => array_merge($plan->sections ?? [], array_map(fn ($v) => trim((string) $v), $data['sections'] ?? [])),
            'channel_roles' => array_merge($plan->channel_roles ?? [], array_map(fn ($v) => trim((string) $v), $data['channel_roles'] ?? [])),
        ]);

        return back()->with('status', 'Đã lưu nội dung kế hoạch.');
    }

    public function kpis(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $data = $request->validate([
            'kpis' => ['array'],
            'kpis.*.period' => ['required', Rule::in(array_column($plan->periods(), 'key'))],
            'kpis.*.channel' => ['required', Rule::in($plan->brief_snapshot['channels'] ?? [])],
            'kpis.*.metric' => ['nullable', 'string', 'max:120'],
            'kpis.*.baseline' => ['nullable', 'numeric', 'min:0'],
            'kpis.*.target' => ['nullable', 'numeric', 'min:0'],
        ]);
        $kpis = collect($data['kpis'] ?? [])->filter(fn ($k) => filled($k['metric'] ?? null))->map(fn ($k) => [
            'period' => $k['period'], 'channel' => $k['channel'], 'metric' => trim($k['metric']),
            'baseline' => isset($k['baseline']) && $k['baseline'] !== '' ? (float) $k['baseline'] : null,
            'target' => isset($k['target']) && $k['target'] !== '' ? (float) $k['target'] : null,
        ])->values()->all();
        $plan->update(['kpis' => $kpis]);

        return back()->with('status', 'Đã lưu KPI.');
    }

    public function budget(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);

        return view('mktplan::plans.budget', ['company' => $company, 'plan' => $plan, 'cost' => (new CostCalculator)->for($plan)]);
    }

    public function destroy(Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $plan->delete();

        return redirect()->route('mktplan.plans.index')->with('status', 'Đã xoá kế hoạch "'.$plan->title.'".');
    }
}
