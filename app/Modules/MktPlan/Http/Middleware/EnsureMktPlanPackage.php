<?php

namespace App\Modules\MktPlan\Http\Middleware;

use App\Models\Company;
use App\Support\Packages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chỉ dùng được khi công ty đang chọn đã bật gói "Plan Marketing". */
class EnsureMktPlanPackage
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = app(Company::class);
        if (! Packages::enabled($company, Packages::MKT_PLAN)) {
            abort_unless($request->user()->isStaff(), 404);
            abort(403, 'Gói "Plan Marketing" chưa được bật cho '.$company->name.'. Bật ở Công ty → '.$company->name.' → Gói đang dùng.');
        }

        return $next($request);
    }
}
