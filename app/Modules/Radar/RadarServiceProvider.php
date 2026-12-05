<?php

namespace App\Modules\Radar;

use App\Models\Company;
use App\Models\User;
use App\Modules\Radar\Console\CheckStale;
use App\Modules\Radar\Console\PruneRawItems;
use App\Modules\Radar\Support\RadarAccess;
use App\Support\CompanyNav;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Module Radar: mọi thứ của tính năng trend/đối thủ/gợi ý nội dung nằm trong app/Modules/Radar.
 * Tắt module: RADAR_ENABLED=false (menu và API biến mất, dữ liệu giữ nguyên).
 */
class RadarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/radar.php', 'radar');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'radar');
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([PruneRawItems::class, CheckStale::class]);
        }

        // Nhóm "Radar" trong menu trái của khu vực công ty (chỉ khi được xem Radar của công ty đó)
        // Nhóm "Radar" trong menu trái của khu vực công ty: chỉ hiện khi công ty đã được bật Radar
        // (khách còn cần RADAR_CUSTOMER_ACCESS=true)
        CompanyNav::register(function (User $user, Company $company) {
            if (! RadarAccess::companyHasModule($company) || ! RadarAccess::canViewCompany($user, $company)) {
                return null;
            }

            return [
                'key' => 'radar',
                'label' => 'Radar',
                'badge' => config('radar.customer_access') ? null : 'admin',
                'items' => [
                    CompanyNav::item(route('radar.company.trends'), 'ti-trending-up', 'Trend cho bạn', 'radar.company.trends'),
                    CompanyNav::item(route('radar.company.ideas'), 'ti-bulb', 'Ý tưởng nội dung', 'radar.company.ideas'),
                    CompanyNav::item(route('radar.company.plans'), 'ti-calendar', 'Kế hoạch tháng', 'radar.company.plans'),
                ],
            ];
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (! config('radar.enabled')) {
                return;
            }
            $schedule->command('radar:prune')->dailyAt('03:40')->withoutOverlapping();
            $schedule->command('radar:check-stale')->hourly()->withoutOverlapping();
        });
    }
}
