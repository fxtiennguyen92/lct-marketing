<?php

namespace App\Modules\Radar\Http\Middleware;

use App\Modules\Radar\Support\RadarAccess;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRadarOperator
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(RadarAccess::canOperate($request->user()), 403, 'Chỉ quản trị viên được vào khu vực Radar.');

        return $next($request);
    }
}
