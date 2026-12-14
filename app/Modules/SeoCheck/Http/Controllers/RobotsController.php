<?php

namespace App\Modules\SeoCheck\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * robots.txt theo tên miền:
 * - check-seo: cho phép trang chủ, chặn trang kết quả (/r/) và API (/checks), khai báo sitemap
 * - marketing (dashboard): giữ như file tĩnh cũ, cho phép tất cả (chặn dashboard: để sau, xem kế hoạch mục 12)
 */
class RobotsController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $domain = (string) config('seocheck.public_domain');

        if (config('seocheck.enabled') && $domain !== '' && strcasecmp($request->getHost(), $domain) === 0) {
            $body = "User-agent: *\nAllow: /\nDisallow: /r/\nDisallow: /checks\n\nSitemap: https://{$domain}/sitemap.xml\n";
        } else {
            $body = "User-agent: *\nDisallow:\n";
        }

        return response($body, 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
