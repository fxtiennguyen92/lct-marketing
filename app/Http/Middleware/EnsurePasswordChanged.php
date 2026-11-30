<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Tài khoản đang dùng mật khẩu tạm (must_change_password) thì phải đặt mật khẩu mới trước khi vào các trang khác. */
class EnsurePasswordChanged
{
    private const ALLOWED = ['password.change', 'password.change.update', 'logout'];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user?->must_change_password && ! $request->routeIs(...self::ALLOWED)) {
            if ($request->expectsJson()) {
                abort(403, 'Cần đặt mật khẩu mới trước.');
            }
            if ($request->isMethod('GET')) {
                $request->session()->put('url.intended', $request->fullUrl());
            }

            return redirect()->route('password.change');
        }

        return $next($request);
    }
}
