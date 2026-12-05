<?php

namespace App\Modules\Progress\Http\Middleware;

use App\Models\Company;
use App\Support\Packages;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Chỉ dùng được khi công ty đang chọn đã bật gói "Quản lý tiến độ". */
class EnsureProgressPackage
{
    public function handle(Request $request, Closure $next): Response
    {
        $company = app(Company::class);
        if (! Packages::enabled($company, Packages::PROGRESS)) {
            abort_unless($request->user()->isStaff(), 404);
            abort(403, 'Gói "Quản lý tiến độ" chưa được bật cho '.$company->name.'. Bật ở Quản trị → Công ty → '.$company->name.' → Gói đang dùng.');
        }

        return $next($request);
    }
}
