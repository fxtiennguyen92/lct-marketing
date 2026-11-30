<?php

namespace App\Integrations\Meta;

use App\Integrations\IntegrationException;
use App\Models\Company;
use App\Models\Setting;
use Carbon\CarbonImmutable;

/**
 * Token Meta dùng để đọc Page:
 *  1. Token riêng của công ty (System User của Business khác, hoặc token cá nhân của người được khách thêm vào Page),
 *  2. nếu không: System User token chung của Business Manager (Quản trị → Cài đặt).
 */
class MetaCredentials
{
    public const SETTING = 'meta_system_user_token';

    public const APP_ID = 'meta_app_id';

    public const APP_SECRET = 'meta_app_secret';

    /** Quyền bắt buộc để đọc Page; quyền Instagram là tuỳ chọn. */
    public const REQUIRED_SCOPES = ['pages_show_list', 'pages_read_engagement', 'read_insights'];

    public const INSTAGRAM_SCOPES = ['instagram_basic', 'instagram_manage_insights'];

    public function __construct(private MetaApi $meta) {}

    public function systemToken(): ?string
    {
        return Setting::get(self::SETTING) ?: null;
    }

    public function tokenFor(Company $company): ?string
    {
        return $company->connection('facebook')?->access_token ?: $this->systemToken();
    }

    public function appId(): ?string
    {
        return Setting::get(self::APP_ID) ?: null;
    }

    public function appSecret(): ?string
    {
        return Setting::get(self::APP_SECRET) ?: null;
    }

    public function hasApp(): bool
    {
        return $this->appId() && $this->appSecret();
    }

    /**
     * Thông tin token qua /debug_token: loại (USER, SYSTEM_USER, PAGE), hạn dùng, quyền.
     *
     * @return array{type: ?string, expires_at: ?CarbonImmutable, scopes: list<string>}|null  null nếu Meta không trả thông tin
     */
    public function inspect(string $token): ?array
    {
        $res = $this->meta->get('/debug_token', [
            'input_token' => $token,
            // Có App ID/Secret thì dùng app token (xem được mọi token của app), không thì token tự xem chính nó
            'access_token' => $this->hasApp() ? $this->appId().'|'.$this->appSecret() : $token,
        ]);
        $d = $res['data'] ?? [];
        if (! isset($d['type']) && ! isset($d['scopes'])) {
            return null;
        }
        $exp = (int) ($d['expires_at'] ?? 0);

        return [
            'type' => $d['type'] ?? null,
            'expires_at' => $exp > 0 ? CarbonImmutable::createFromTimestamp($exp) : null,
            'scopes' => array_values($d['scopes'] ?? []),
        ];
    }

    /** Đổi token người dùng ngắn hạn (~1–2 giờ) sang dài hạn (~60 ngày). Cần App ID + App Secret. */
    public function exchangeLongLived(string $token): string
    {
        if (! $this->hasApp()) {
            throw new IntegrationException('Chưa nhập App ID / App Secret của app Meta ở Quản trị → Cài đặt.');
        }
        $res = $this->meta->get('/oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => $this->appId(),
            'client_secret' => $this->appSecret(),
            'fb_exchange_token' => $token,
        ]);

        return $res['access_token'] ?? throw new IntegrationException('Meta không trả về token dài hạn.');
    }
}
