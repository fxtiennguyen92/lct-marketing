<?php

namespace App\Integrations\Google;

use App\Integrations\IntegrationException;
use App\Models\Connection;
use Illuminate\Support\Facades\Http;

class GoogleOAuth
{
    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const USERINFO_URL = 'https://openidconnect.googleapis.com/v1/userinfo';

    public function authorizationUrl(string $state): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => config('services.google.client_id'),
            'redirect_uri' => config('services.google.redirect'),
            'response_type' => 'code',
            'scope' => implode(' ', config('services.google.scopes')),
            'access_type' => 'offline',   // để nhận refresh_token
            // select_account: luôn cho chọn tài khoản Google (mỗi công ty có thể là một tài khoản khác)
            // consent: luôn trả refresh_token, kể cả khi đã cấp quyền trước đó
            'prompt' => 'select_account consent',
            'include_granted_scopes' => 'true',
            'state' => $state,
        ]);
    }

    /** @return array{access_token: string, refresh_token: ?string, expires_in: int, scope: string, email: ?string} */
    public function exchangeCode(string $code): array
    {
        $res = Http::asForm()->post(self::TOKEN_URL, [
            'code' => $code,
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'redirect_uri' => config('services.google.redirect'),
            'grant_type' => 'authorization_code',
        ]);

        if ($res->failed()) {
            throw new IntegrationException('Google từ chối mã xác thực: '.$res->json('error_description', $res->body()));
        }

        $data = $res->json();
        $data['email'] = Http::withToken($data['access_token'])->get(self::USERINFO_URL)->json('email');

        return $data;
    }

    /** Access token còn hạn, tự làm mới nếu sắp hết hạn. */
    public function accessToken(Connection $connection): string
    {
        if (! $connection->isExpired()) {
            return $connection->access_token;
        }

        if (! $connection->refresh_token) {
            throw IntegrationException::reauth();
        }

        $res = Http::asForm()->post(self::TOKEN_URL, [
            'client_id' => config('services.google.client_id'),
            'client_secret' => config('services.google.client_secret'),
            'refresh_token' => $connection->refresh_token,
            'grant_type' => 'refresh_token',
        ]);

        if ($res->json('error') === 'invalid_grant') {
            throw IntegrationException::reauth();
        }
        if ($res->failed()) {
            throw new IntegrationException('Không làm mới được token Google: '.$res->body());
        }

        $connection->forceFill([
            'access_token' => $res->json('access_token'),
            'expires_at' => now()->addSeconds((int) $res->json('expires_in', 3600)),
        ])->save();

        return $connection->access_token;
    }
}
