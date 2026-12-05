<?php

namespace App\Integrations\Google;

use App\Integrations\HttpClient;
use App\Integrations\IntegrationException;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Xác thực Google bằng Service Account: không cần đăng nhập, không hết hạn.
 * Với mỗi khách hàng chỉ cần thêm email của service account làm Viewer trong GA4,
 * làm người dùng trong Search Console và làm người dùng Chỉ đọc trong Google Ads (hoặc MCC).
 */
class ServiceAccount
{
    public const SETTING = 'google_service_account';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    // Phạm vi truy cập: GA4, Search Console, Google Sheets (bảng tiến độ) chỉ đọc; Google Ads không có phạm vi
    // chỉ đọc riêng, quyền đọc/ghi thực tế do vai trò của Service Account trong tài khoản Ads quyết định (Chỉ đọc)
    private const SCOPES = 'https://www.googleapis.com/auth/analytics.readonly https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/spreadsheets.readonly https://www.googleapis.com/auth/adwords';

    /** @return array{client_email: string, private_key: string, project_id?: string}|null */
    public function credentials(): ?array
    {
        $raw = Setting::get(self::SETTING);
        $data = $raw ? json_decode($raw, true) : null;

        return is_array($data) && ! empty($data['client_email']) && ! empty($data['private_key']) ? $data : null;
    }

    public function configured(): bool
    {
        return $this->credentials() !== null;
    }

    public function email(): ?string
    {
        return $this->credentials()['client_email'] ?? null;
    }

    /** Kiểm tra nội dung file JSON trước khi lưu. Trả về thông báo lỗi hoặc null. */
    public static function validateJson(string $json): ?string
    {
        $data = json_decode($json, true);
        if (! is_array($data)) {
            return 'Không đọc được nội dung JSON.';
        }
        if (($data['type'] ?? null) !== 'service_account') {
            return 'Đây không phải file khoá của Service Account ("type" phải là "service_account").';
        }
        if (empty($data['client_email']) || empty($data['private_key'])) {
            return 'File thiếu client_email hoặc private_key.';
        }
        if (! openssl_pkey_get_private($data['private_key'])) {
            return 'private_key không hợp lệ.';
        }

        return null;
    }

    public function accessToken(): string
    {
        $cred = $this->credentials();
        if (! $cred) {
            throw IntegrationException::reauth('Chưa cấu hình Service Account Google (Quản trị → Cài đặt).');
        }

        return Cache::remember('google_sa_token:'.md5($cred['client_email'].$cred['private_key'].self::SCOPES), now()->addMinutes(50), function () use ($cred) {
            $now = time();
            $header = $this->b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
            $claims = $this->b64(json_encode([
                'iss' => $cred['client_email'],
                'scope' => self::SCOPES,
                'aud' => self::TOKEN_URL,
                'iat' => $now,
                'exp' => $now + 3600,
            ]));
            $signature = '';
            if (! openssl_sign("{$header}.{$claims}", $signature, $cred['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new IntegrationException('Không ký được yêu cầu bằng khoá của Service Account.');
            }

            $res = HttpClient::send(fn ($http) => $http->asForm()->post(self::TOKEN_URL, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => "{$header}.{$claims}.".$this->b64($signature),
            ]), 'Google (oauth2.googleapis.com)');
            if ($res->failed()) {
                throw IntegrationException::reauth('Google từ chối Service Account: '.$res->json('error_description', $res->body()).'. Có thể khoá đã bị xoá trên Google Cloud.');
            }

            return $res->json('access_token');
        });
    }

    private function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }
}
