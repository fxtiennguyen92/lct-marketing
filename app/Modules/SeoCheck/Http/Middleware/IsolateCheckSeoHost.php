<?php

namespace App\Modules\SeoCheck\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware toàn cục (chạy trước khi tìm route): trên tên miền công khai của check-seo chỉ cho phép
 * các đường dẫn của check-seo. Login, dashboard, admin, radar-api, cron… của LicorMarketing đều trả 404.
 * Module tắt (SEOCHECK_ENABLED=false) thì tên miền này trả 404 toàn bộ.
 */
class IsolateCheckSeoHost
{
    public function handle(Request $request, Closure $next): Response
    {
        $domain = (string) config('seocheck.public_domain');

        if ($domain !== '' && strcasecmp($request->getHost(), $domain) === 0) {
            abort_unless(config('seocheck.enabled') && $request->is(...config('seocheck.public_paths')), 404);
        }

        return $next($request);
    }
}
