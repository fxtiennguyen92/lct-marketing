<?php

namespace App\Modules\Radar;

use App\Modules\Radar\Console\CheckStale;
use App\Modules\Radar\Console\PruneRawItems;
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

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (! config('radar.enabled')) {
                return;
            }
            $schedule->command('radar:prune')->dailyAt('03:40')->withoutOverlapping();
            $schedule->command('radar:check-stale')->hourly()->withoutOverlapping();
        });
    }
}
