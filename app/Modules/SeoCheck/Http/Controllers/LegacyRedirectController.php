<?php

namespace App\Modules\SeoCheck\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** marketing.…/check-seo/{path} → 301 https://check-seo.…/{path} (giữ nguyên query string) */
class LegacyRedirectController extends Controller
{
    public function __invoke(Request $request, ?string $path = null): RedirectResponse
    {
        $target = 'https://'.config('seocheck.public_domain').'/'.ltrim((string) $path, '/');
        $query = $request->getQueryString();

        return redirect()->away($target.($query ? '?'.$query : ''), 301);
    }
}
