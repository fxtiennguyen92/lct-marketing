<?php

namespace App\Modules\Radar\Support;

use App\Models\Company;
use App\Models\User;
use App\Modules\Radar\Models\CompanyModule;

/** Ai được thấy Radar ở đâu. */
class RadarAccess
{
    public const MODULE = 'radar';

    public static function enabled(): bool
    {
        return (bool) config('radar.enabled');
    }

    /** Khu vực vận hành Radar (mọi ngành, mọi công ty): chỉ quản trị viên. */
    public static function canOperate(?User $user): bool
    {
        return self::enabled() && (bool) $user?->isAdmin();
    }

    public static function companyHasModule(Company $company): bool
    {
        return CompanyModule::where('company_id', $company->id)->where('module', self::MODULE)->exists();
    }

    /**
     * Trang Radar của một công ty:
     * - quản trị viên: luôn thấy (để kiểm tra trước khi bật cho khách)
     * - người khác: công ty phải được bật module VÀ đã mở cho khách (RADAR_CUSTOMER_ACCESS)
     */
    public static function canViewCompany(?User $user, Company $company): bool
    {
        if (! self::enabled() || ! $user) {
            return false;
        }
        if ($user->isAdmin()) {
            return true;
        }

        return config('radar.customer_access') && $user->canAccessCompany($company) && self::companyHasModule($company);
    }
}
