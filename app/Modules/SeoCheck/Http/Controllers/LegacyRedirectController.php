<?php

namespace App\Modules\SeoCheck\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * marketing.…/check-seo/{path} → https://check-seo.…/{path} (giữ nguyên query string).
 * Production: 301 sang https. Máy local (APP_ENV=local): 302, giữ http và cổng đang chạy
 * (vd http://check-seo.localhost:8000) để trình duyệt không nhớ chuyển hướng sai.
 */
class LegacyRedirectController extends Controller
{
    public function __invoke(Request $request, ?string $path = null): RedirectResponse
    {
        $domain = (string) config('seocheck.public_domain');
        $local = app()->environment('local');

        $base = $local
            ? $request->getScheme().'://'.$domain.(in_array($request->getPort(), [80, 443], true) ? '' : ':'.$request->getPort())
            : 'https://'.$domain;
        $query = $request->getQueryString();

        return redirect()->away($base.'/'.ltrim((string) $path, '/').($query ? '?'.$query : ''), $local ? 302 : 301);
    }
}
