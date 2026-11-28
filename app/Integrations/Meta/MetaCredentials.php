<?php

namespace App\Integrations\Meta;

use App\Models\Company;
use App\Models\Setting;

/**
 * Token Meta dùng để đọc Page:
 *  1. Token riêng của công ty (dán tay hoặc đăng nhập Facebook) nếu có,
 *  2. nếu không: System User token chung của Business Manager (Quản trị → Cài đặt).
 */
class MetaCredentials
{
    public const SETTING = 'meta_system_user_token';

    public function systemToken(): ?string
    {
        return Setting::get(self::SETTING) ?: null;
    }

    public function tokenFor(Company $company): ?string
    {
        return $company->connection('facebook')?->access_token ?: $this->systemToken();
    }
}
