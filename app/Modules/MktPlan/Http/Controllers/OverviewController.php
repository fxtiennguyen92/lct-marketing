<?php

namespace App\Modules\MktPlan\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\Comment;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Models\RateCard;
use App\Modules\MktPlan\Support\AiClient;
use App\Modules\MktPlan\Support\Completeness;

/**
 * Tổng quan Plan Marketing của công ty: các bước Brief → Kế hoạch dài hạn → Chiến dịch → Lịch nội dung → Khách duyệt,
 * bước nào đã xong, bước tiếp theo cần làm.
 */
class OverviewController extends Controller
{
    public function __invoke(Company $company)
    {
        $brief = Brief::where('company_id', $company->id)->with('personas')->first();

        return view('mktplan::overview', [
            'company' => $company,
            'brief' => $brief,
            'completeness' => Completeness::of($brief),
            'unpricedRates' => RateCard::whereNull('price_low')->orWhereNull('price_high')->count(),
            'plan' => $plan = Plan::where('company_id', $company->id)->withCount(['campaigns', 'posts'])->latest()->first(),
            'planCount' => Plan::where('company_id', $company->id)->count(),
            'openComments' => $plan ? Comment::where('plan_id', $plan->id)->whereNull('resolved_at')->where('is_client', true)->count() : 0,
            'aiReady' => AiClient::configured(),
        ]);
    }
}
