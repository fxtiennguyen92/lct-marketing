<?php

namespace App\Modules\SeoCheck;

use App\Modules\SeoCheck\Http\Middleware\IsolateCheckSeoHost;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/**
 * Module SeoCheck: công cụ kiểm tra SEO cho thời AI search, chạy công khai ở SEOCHECK_PUBLIC_DOMAIN.
 * Kế hoạch: Project "Mkt" → claude/seo-check-plan.md
 */
class SeoCheckServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/seocheck.php', 'seocheck');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'seocheck');
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        // Chạy trước khi tìm route, cho mọi request (kể cả nhóm không có middleware "web" như /radar-api)
        $this->app->make(Kernel::class)->prependMiddleware(IsolateCheckSeoHost::class);

        RateLimiter::for('seocheck', function (Request $request) {
            $limits = config('seocheck.limits');

            return [
                Limit::perHour($limits['per_hour'])->by('h:'.$request->ip())->response(fn () => self::tooMany('Bạn đã kiểm tra '.$limits['per_hour'].' lần trong giờ qua. Vui lòng thử lại sau.')),
                Limit::perDay($limits['per_day'])->by('d:'.$request->ip())->response(fn () => self::tooMany('Bạn đã dùng hết '.$limits['per_day'].' lượt kiểm tra hôm nay. Vui lòng quay lại vào ngày mai.')),
            ];
        });
    }

    private static function tooMany(string $message)
    {
        return back()->withInput()->withErrors(['url' => $message]);
    }
}
