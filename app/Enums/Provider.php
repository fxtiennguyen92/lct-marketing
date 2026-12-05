<?php

namespace App\Enums;

enum Provider: string
{
    case Ga4 = 'ga4';
    case Gsc = 'gsc';
    case GoogleAds = 'google_ads';
    case Facebook = 'facebook';
    case Instagram = 'instagram';

    public function label(): string
    {
        return match ($this) {
            self::Ga4 => 'Google Analytics 4',
            self::Gsc => 'Search Console',
            self::GoogleAds => 'Google Ads',
            self::Facebook => 'Facebook Page',
            self::Instagram => 'Instagram',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Ga4 => 'GA4',
            self::Gsc => 'GSC',
            self::GoogleAds => 'Ads',
            self::Facebook => 'FB',
            self::Instagram => 'IG',
        };
    }

    /** Tài khoản OAuth cần để truy cập nguồn này. */
    public function connectionProvider(): string
    {
        return match ($this) {
            self::Ga4, self::Gsc, self::GoogleAds => 'google',
            self::Facebook, self::Instagram => 'facebook',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Ga4 => 'ti-chart-line',
            self::Gsc => 'ti-search',
            self::GoogleAds => 'ti-ad-2',
            self::Facebook => 'ti-brand-facebook',
            self::Instagram => 'ti-brand-instagram',
        };
    }
}
