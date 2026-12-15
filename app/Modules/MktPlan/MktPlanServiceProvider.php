<?php

namespace App\Modules\MktPlan;

use App\Models\Company;
use App\Models\User;
use App\Support\CompanyNav;
use App\Support\Packages;
use Illuminate\Support\ServiceProvider;

/**
 * Module Plan Marketing: Quản lý lập kế hoạch marketing dài hạn, 1–12 tháng (Facebook, LinkedIn trang công ty, Blog)
 * cho khách, khách duyệt và góp ý. Chỉ dùng được khi công ty bật gói "Plan Marketing".
 * Kế hoạch: Project "Mkt" → claude/mkt-plan.md
 */
class MktPlanServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/config/mktplan.php', 'mktplan');
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/Database/migrations');
        $this->loadViewsFrom(__DIR__.'/resources/views', 'mktplan');
        $this->loadRoutesFrom(__DIR__.'/routes.php');

        // Menu trái: nhóm "Plan Marketing" khi công ty đã bật gói. Giai đoạn 1 chỉ Quản trị/Quản lý thấy
        // (khách sẽ thấy khi có kế hoạch gửi duyệt).
        CompanyNav::register(function (User $user, Company $company) {
            if (! $user->isStaff() || ! Packages::enabled($company, Packages::MKT_PLAN)) {
                return null;
            }

            return ['key' => 'mktplan', 'label' => 'Plan Marketing', 'icon' => 'ti-calendar-stats', 'order' => 20, 'items' => [
                CompanyNav::item(route('mktplan.overview'), 'ti-route', 'Tổng quan', 'mktplan.overview'),
                CompanyNav::item(route('mktplan.brief.edit'), 'ti-id-badge-2', 'Brief & persona', ['mktplan.brief.*', 'mktplan.personas.*']),
            ]];
        });
    }
}
