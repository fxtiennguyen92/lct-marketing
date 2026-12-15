<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Http\Controllers\Concerns\ResolvesPlan;
use App\Modules\MktPlan\Models\Campaign;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Support\Pricing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Chiến dịch của kế hoạch: xem (theo giai đoạn), thêm, sửa, xoá. */
class CampaignController extends Controller
{
    use ResolvesPlan;

    public function index(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $campaigns = $plan->campaigns()->withCount('posts')->get();
        $comments = $plan->comments()->where('target_type', 'campaign')->with('user')->get()->groupBy('target_id');

        return view('mktplan::plans.campaigns', ['company' => $company, 'plan' => $plan, 'campaigns' => $campaigns, 'comments' => $comments]);
    }

    public function store(Request $request, Company $company, Plan $plan)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        $campaign = new Campaign(['sort' => (int) $plan->campaigns()->max('sort') + 1]);
        $campaign->plan_id = $plan->id;
        $campaign->fill($this->validated($request, $plan))->save();

        return redirect()->route('mktplan.plans.campaigns', $plan)->with('status', 'Đã thêm chiến dịch "'.$campaign->name.'".');
    }

    public function update(Request $request, Company $company, Plan $plan, Campaign $campaign)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        abort_unless($campaign->plan_id === $plan->id, 404);
        $campaign->update($this->validated($request, $plan));

        return redirect()->route('mktplan.plans.campaigns', $plan)->with('status', 'Đã lưu chiến dịch "'.$campaign->name.'".');
    }

    public function destroy(Company $company, Plan $plan, Campaign $campaign)
    {
        $plan = $this->plan($company, $plan);
        $this->editable($plan);
        abort_unless($campaign->plan_id === $plan->id, 404);
        $campaign->delete();

        return redirect()->route('mktplan.plans.campaigns', $plan)->with('status', 'Đã xoá chiến dịch "'.$campaign->name.'".');
    }

    private function validated(Request $request, Plan $plan): array
    {
        $from = $plan->start_month->toDateString();
        $to = $plan->endMonth()->endOfMonth()->toDateString();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(array_keys(Campaign::TYPES))],
            'funnel' => ['required', Rule::in(array_keys(Campaign::FUNNELS))],
            'channels' => ['required', 'array', 'min:1'],
            'channels.*' => [Rule::in($plan->brief_snapshot['channels'] ?? [])],
            'start_date' => ['required', 'date', "after_or_equal:{$from}", "before_or_equal:{$to}"],
            'end_date' => ['required', 'date', 'after_or_equal:start_date', "before_or_equal:{$to}"],
            'objective' => ['nullable', 'string', 'max:2000'],
            'key_message' => ['nullable', 'string', 'max:2000'],
            'persona_name' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'ad_objective' => ['nullable', Rule::in(array_keys(Pricing::OBJECTIVES))],
            'ad_budget' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'lead_target' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'kpis' => ['array'],
            'kpis.*.metric' => ['nullable', 'string', 'max:120'],
            'kpis.*.target' => ['nullable', 'numeric', 'min:0'],
        ], [], ['name' => 'tên chiến dịch', 'channels' => 'kênh', 'start_date' => 'ngày bắt đầu', 'end_date' => 'ngày kết thúc']);
        $data['kpis'] = collect($data['kpis'] ?? [])->filter(fn ($k) => filled($k['metric'] ?? null))
            ->map(fn ($k) => ['metric' => trim($k['metric']), 'target' => isset($k['target']) && $k['target'] !== '' ? (float) $k['target'] : null])->values()->all() ?: null;

        return $data;
    }
}
