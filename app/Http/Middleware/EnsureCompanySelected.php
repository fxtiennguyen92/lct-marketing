<?php

namespace App\Http\Middleware;

use App\Models\Company;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mỗi dashboard chỉ dành cho một công ty. Middleware này xác định công ty đang xem:
 * - Nếu user đã chọn và còn quyền → dùng công ty đó.
 * - Nếu user chỉ có 1 công ty → tự chọn.
 * - Nếu có nhiều → chuyển tới trang chọn công ty.
 */
class EnsureCompanySelected
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $company = $user->currentCompany;

        if (! $company || ! $user->canAccessCompany($company)) {
            $companies = $user->accessibleCompanies()->limit(2)->get();

            if ($companies->count() === 1) {
                $company = $companies->first();
                $user->forceFill(['current_company_id' => $company->id])->save();
            } elseif ($companies->isEmpty()) {
                return $user->isStaff()
                    ? redirect()->route('admin.companies.index')->with('status', 'Hãy tạo công ty đầu tiên.')
                    : response()->view('companies.none', [], 403);
            } else {
                return redirect()->route('companies.select');
            }
        }

        $company->load(['dataSources', 'connections']);
        $request->attributes->set('company', $company);
        app()->instance(Company::class, $company);
        View::share('currentCompany', $company);

        return $next($request);
    }
}
