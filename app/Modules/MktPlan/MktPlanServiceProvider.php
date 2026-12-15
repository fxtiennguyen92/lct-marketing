<?php

namespace App\Modules\MktPlan;

use App\Models\Company;
use App\Models\User;
use App\Modules\MktPlan\Models\Comment;
use App\Modules\MktPlan\Models\Plan;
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

        // Menu trái: nhóm "Plan Marketing" khi công ty đã bật gói. Quản trị/Quản lý thấy đủ; khách chỉ thấy khi đã có kế hoạch gửi duyệt.
        CompanyNav::register(function (User $user, Company $company) {
            if (! Packages::enabled($company, Packages::MKT_PLAN)) {
                return null;
            }
            $planRoutes = ['mktplan.plans.*', 'mktplan.posts.*'];
            if (! $user->isStaff()) {
                $pending = Plan::where('company_id', $company->id)->where('status', 'sent')->count();
                if (! Plan::where('company_id', $company->id)->where('status', '!=', 'draft')->exists()) {
                    return null;
                }

                return ['key' => 'mktplan', 'label' => 'Plan Marketing', 'icon' => 'ti-calendar-stats', 'order' => 20, 'items' => [
                    CompanyNav::item(route('mktplan.plans.index'), 'ti-target-arrow', 'Kế hoạch marketing', $planRoutes, $pending ? ['badge' => $pending, 'badge_title' => 'Kế hoạch chờ bạn duyệt'] : []),
                ]];
            }
            $open = Comment::whereNull('resolved_at')->where('is_client', true)
                ->whereIn('plan_id', Plan::where('company_id', $company->id)->select('id'))->count();

            return ['key' => 'mktplan', 'label' => 'Plan Marketing', 'icon' => 'ti-calendar-stats', 'order' => 20, 'items' => [
                CompanyNav::item(route('mktplan.overview'), 'ti-route', 'Tổng quan', 'mktplan.overview'),
                CompanyNav::item(route('mktplan.brief.edit'), 'ti-id-badge-2', 'Brief & persona', ['mktplan.brief.*', 'mktplan.personas.*']),
                CompanyNav::item(route('mktplan.plans.index'), 'ti-target-arrow', 'Kế hoạch', $planRoutes, $open ? ['badge' => $open, 'badge_title' => 'Góp ý của khách chưa xử lý'] : []),
            ]];
        });
    }
}
