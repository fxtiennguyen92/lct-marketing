<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanyModule;

/**
 * Các gói (package) của một công ty, hiển thị và bật/tắt ở Quản trị → Công ty → sửa công ty.
 *
 *   always       luôn bật, không tắt được (gói nền: dashboard web & fanpage)
 *   toggle       bật/tắt theo công ty (lưu ở bảng company_modules)
 *   coming_soon  chưa mở (Sắp ra mắt)
 */
class Packages
{
    public const WEB = 'web';

    public const PROGRESS = 'progress';

    public const RADAR = 'radar';

    public const MKT_PLAN = 'mkt_plan';

    public static function all(): array
    {
        return [
            self::WEB => [
                'name' => 'Quản lý Web & Fanpage',
                'icon' => 'ti-layout-dashboard',
                'description' => 'Dashboard số liệu GA4, Search Console, Google Ads, Facebook, Instagram.',
                'mode' => 'always',
            ],
            self::PROGRESS => [
                'name' => 'Quản lý tiến độ',
                'icon' => 'ti-list-check',
                'description' => 'Đọc Google Sheet tiến độ (các sheet "Timeline "), báo cáo task đang làm, hoàn thành, trễ theo kênh.',
                'mode' => 'toggle',
            ],
            self::MKT_PLAN => [
                'name' => 'Plan Marketing',
                'icon' => 'ti-calendar-stats',
                'description' => 'Lập kế hoạch marketing dài hạn (1–12 tháng) cho Facebook, LinkedIn, Blog: brief, persona, chiến dịch, lịch đăng; khách duyệt và góp ý.',
                'mode' => 'toggle',
            ],
            self::RADAR => [
                'name' => 'Radar',
                'icon' => 'ti-radar',
                'description' => 'Trend theo ngành, theo dõi đối thủ, gợi ý nội dung và kế hoạch tháng bằng AI.',
                'mode' => 'coming_soon',
            ],
        ];
    }

    public static function enabled(Company $company, string $key): bool
    {
        $mode = self::all()[$key]['mode'] ?? null;

        return match ($mode) {
            'always' => true,
            'toggle' => CompanyModule::where('company_id', $company->id)->where('module', $key)->exists(),
            default => false,
        };
    }

    /** Bật hoặc tắt gói (chỉ gói dạng toggle). Tắt không xoá dữ liệu đã có. */
    public static function set(Company $company, string $key, bool $on, ?int $userId = null): void
    {
        abort_unless((self::all()[$key]['mode'] ?? null) === 'toggle', 422, 'Gói này không bật/tắt được.');
        if ($on) {
            CompanyModule::firstOrCreate(['company_id' => $company->id, 'module' => $key], ['enabled_by' => $userId]);
        } else {
            CompanyModule::where('company_id', $company->id)->where('module', $key)->delete();
        }
    }
}
