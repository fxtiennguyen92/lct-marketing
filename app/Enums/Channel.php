<?php

namespace App\Enums;

use App\Models\Company;

/**
 * Kênh marketing: mỗi kênh có một dashboard riêng (menu trái, dưới Dashboard),
 * chỉ chứa widget của các nguồn dữ liệu thuộc kênh đó.
 * Dashboard tổng (mọi kênh) dùng khoá Channel::OVERVIEW trong cột dashboards.channel.
 */
enum Channel: string
{
    case Web = 'web';
    case Ads = 'ads';
    case Facebook = 'facebook';
    case Instagram = 'instagram';

    public const OVERVIEW = 'overview';

    public function label(): string
    {
        return match ($this) {
            self::Web => 'Google Web',
            self::Ads => 'Google Ads',
            self::Facebook => 'Facebook',
            self::Instagram => 'Instagram',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Web => 'ti-world',
            self::Ads => 'ti-ad-2',
            self::Facebook => 'ti-brand-facebook',
            self::Instagram => 'ti-brand-instagram',
        };
    }

    /** @return list<Provider> */
    public function providers(): array
    {
        return match ($this) {
            self::Web => [Provider::Ga4, Provider::Gsc],
            self::Ads => [Provider::GoogleAds],
            self::Facebook => [Provider::Facebook],
            self::Instagram => [Provider::Instagram],
        };
    }

    /** @return list<string> */
    public function providerValues(): array
    {
        return array_map(fn (Provider $p) => $p->value, $this->providers());
    }

    /** Kênh có ít nhất một nguồn đã được kết nối (đã chọn tài khoản) cho công ty. */
    public function isConnected(Company $company): bool
    {
        foreach ($this->providers() as $provider) {
            if ($company->source($provider)?->external_id) {
                return true;
            }
        }

        return false;
    }

    /** @return list<self> */
    public static function connectedFor(Company $company): array
    {
        return array_values(array_filter(self::cases(), fn (self $c) => $c->isConnected($company)));
    }
}
