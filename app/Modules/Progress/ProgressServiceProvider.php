<?php

namespace App\Modules\Progress;

use App\Models\Company;
use App\Models\User;
use App\Modules\Progress\Console\SyncProgress;
use App\Modules\Progress\Models\ProgressSource;
use App\Support\CompanyNav;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

/**
 * Module Tiến độ thực hiện: đọc Google Sheet tiến độ (các sheet "Timeline…"), nhập task vào database,
 * báo cáo số task, đang làm, hoàn thành, bắt đầu chậm, hoàn thành chậm — tổng và theo kênh.
 */
class ProgressServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'progress');
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        if ($this->app->runningInConsole()) {
            $this->commands([SyncProgress::class]);
        }

        // Menu trái: chỉ hiện khi công ty đã kết nối Google Sheet tiến độ
        CompanyNav::register(function (User $user, Company $company) {
            if (! ProgressSource::where('company_id', $company->id)->exists()) {
                return null;
            }

            return ['key' => 'progress', 'label' => null, 'order' => 10, 'items' => [
                CompanyNav::item(route('progress.report'), 'ti-list-check', 'Tiến độ thực hiện', 'progress.report'),
            ]];
        });

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('progress:sync')->dailyAt('05:10')->withoutOverlapping();
        });
    }
}
