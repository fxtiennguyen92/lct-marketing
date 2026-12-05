<?php

namespace App\Integrations\Google;

use App\Integrations\HttpClient;
use App\Integrations\IntegrationException;
use Illuminate\Http\Client\Response;

/**
 * Google Ads API (REST + GAQL) bằng Service Account chung.
 *
 * Service Account được thêm làm người dùng (Chỉ đọc) trong tài khoản Ads của khách, hoặc một lần
 * trong tài khoản quản lý (MCC) để đọc mọi tài khoản con. Với tài khoản con, mỗi lần gọi phải gửi
 * header login-customer-id là mã MCC.
 */
class GoogleAdsApi
{
    public function __construct(private ServiceAccount $serviceAccount) {}

    /**
     * Mọi tài khoản quảng cáo đọc được (bỏ tài khoản quản lý, chỉ lấy tài khoản con đang hoạt động).
     *
     * @return list<array{id: string, name: string, login: ?string, currency: ?string}>
     */
    public function accounts(): array
    {
        $ids = array_map(fn ($r) => substr($r, strlen('customers/')),
            $this->request('get', 'customers:listAccessibleCustomers')->json('resourceNames', []));

        $out = [];
        foreach ($ids as $id) {
            try {
                $c = $this->search($id, null, 'SELECT customer.id, customer.descriptive_name, customer.manager, customer.currency_code, customer.status FROM customer')[0]['customer'] ?? null;
            } catch (IntegrationException) {
                continue; // tài khoản đã huỷ hoặc chưa kích hoạt
            }
            if (! $c || ($c['status'] ?? 'ENABLED') !== 'ENABLED') {
                continue;
            }
            if (! ($c['manager'] ?? false)) {
                $out[$id] ??= ['id' => $id, 'name' => ($c['descriptiveName'] ?? '') ?: $id, 'login' => null, 'currency' => $c['currencyCode'] ?? null];

                continue;
            }
            // MCC: liệt kê tài khoản con (mọi cấp) đang hoạt động
            $rows = $this->search($id, $id, "SELECT customer_client.id, customer_client.descriptive_name, customer_client.currency_code, customer_client.manager, customer_client.status FROM customer_client WHERE customer_client.manager = FALSE AND customer_client.status = 'ENABLED'");
            foreach ($rows as $r) {
                $cc = $r['customerClient'];
                $cid = (string) $cc['id'];
                $out[$cid] ??= ['id' => $cid, 'name' => (($cc['descriptiveName'] ?? '') ?: $cid).' — MCC '.self::formatId($id), 'login' => $id, 'currency' => $cc['currencyCode'] ?? null];
            }
        }

        return array_values($out);
    }

    /**
     * Chạy truy vấn GAQL, gom mọi trang kết quả.
     *
     * @return list<array<string, mixed>>
     */
    public function search(string $customerId, ?string $loginCustomerId, string $query): array
    {
        $rows = [];
        $pageToken = null;
        do {
            $res = $this->request('post', "customers/{$customerId}/googleAds:search", array_filter(['query' => $query, 'pageToken' => $pageToken]), $loginCustomerId);
            array_push($rows, ...$res->json('results', []));
            $pageToken = $res->json('nextPageToken');
        } while ($pageToken);

        return $rows;
    }

    /** 1234567890 → 123-456-7890 (cách Google Ads hiển thị). */
    public static function formatId(string $id): string
    {
        return strlen($id) === 10 ? substr($id, 0, 3).'-'.substr($id, 3, 3).'-'.substr($id, 6) : $id;
    }

    private function request(string $method, string $path, array $body = [], ?string $loginCustomerId = null): Response
    {
        $token = $this->serviceAccount->accessToken();
        $url = 'https://googleads.googleapis.com/'.config('integrations.google_ads.api_version').'/'.$path;
        $headers = array_filter([
            'login-customer-id' => $loginCustomerId,
            'developer-token' => config('integrations.google_ads.developer_token'),
        ]);

        $res = HttpClient::send(fn ($http) => $method === 'get'
            ? $http->withToken($token)->withHeaders($headers)->get($url)
            : $http->withToken($token)->withHeaders($headers)->post($url, $body), 'Google Ads (googleads.googleapis.com)');

        return $this->handle($res);
    }

    private function handle(Response $res): Response
    {
        if ($res->successful()) {
            return $res;
        }

        // Mã lỗi chi tiết nằm trong error.details[].errors[].errorCode, vd {"authorizationError": "USER_PERMISSION_DENIED"}
        $raw = json_encode($res->json('error.details', [])).' '.$res->json('error.message', $res->body());
        $email = $this->serviceAccount->email();
        $has = fn (string ...$codes) => collect($codes)->contains(fn ($c) => str_contains($raw, $c));

        throw match (true) {
            $res->status() === 401 => IntegrationException::reauth('Google từ chối khoá Service Account. Kiểm tra lại file khoá trong Cài đặt.'),
            $has('SERVICE_DISABLED', 'has not been used in project', 'is disabled') => IntegrationException::permission(
                'Google Ads API chưa được bật trong Google Cloud project của Service Account. Bật ở console.cloud.google.com → APIs & Services → Library → Google Ads API.'),
            $has('CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION', 'DEVELOPER_TOKEN_NOT_APPROVED', 'ACTION_NOT_PERMITTED') => IntegrationException::permission(
                'Cloud project của Service Account mới có quyền Test, chưa đọc được tài khoản quảng cáo thật. Xin quyền Explorer (hoặc Basic) ở trang Google Ads API trong Google Cloud Console.'),
            $has('USER_PERMISSION_DENIED', 'NOT_ADS_USER', 'CUSTOMER_NOT_FOUND', 'PERMISSION_DENIED') => IntegrationException::permission(
                "Service Account {$email} chưa có quyền với tài khoản Google Ads này. Thêm email này làm người dùng Chỉ đọc trong tài khoản Ads hoặc trong tài khoản quản lý (MCC) chứa nó."),
            $has('CUSTOMER_NOT_ENABLED') => new IntegrationException('Tài khoản Google Ads này chưa kích hoạt hoặc đã bị huỷ.'),
            default => new IntegrationException("Google Ads API lỗi {$res->status()}: ".$res->json('error.message', mb_substr($res->body(), 0, 300))),
        };
    }
}
