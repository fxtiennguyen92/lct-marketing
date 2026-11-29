<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureStaff
{
    public function handle(Request $request, Closure $next, string $level = 'staff'): Response
    {
        $user = $request->user();
        $ok = $level === 'admin' ? $user?->isAdmin() : $user?->isStaff();
        abort_unless($ok, 403, 'Bạn không có quyền truy cập khu vực quản trị.');

        return $next($request);
    }
}
