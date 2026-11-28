<?php

namespace App\Integrations\Google;

use App\Integrations\IntegrationException;
use App\Models\Connection;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Gọi REST API của Google Analytics Data/Admin và Search Console.
 */
class GoogleApi
{
    public function __construct(private GoogleOAuth $oauth, private ServiceAccount $serviceAccount) {}

    /** Không có kết nối OAuth riêng → dùng Service Account chung. */
    private function token(?Connection $c): string
    {
        return $c ? $this->oauth->accessToken($c) : $this->serviceAccount->accessToken();
    }

    /** Danh sách property GA4 mà tài khoản truy cập được. */
    public function ga4Properties(?Connection $c): array
    {
        $out = [];
        $pageToken = null;
        do {
            $res = $this->get($c, 'https://analyticsadmin.googleapis.com/v1beta/accountSummaries', array_filter(['pageSize' => 200, 'pageToken' => $pageToken]));
            foreach ($res->json('accountSummaries', []) as $account) {
                foreach ($account['propertySummaries'] ?? [] as $p) {
                    $out[] = [
                        'id' => str_replace('properties/', '', $p['property']),
                        'name' => $p['displayName'].' — '.($account['displayName'] ?? ''),
                    ];
                }
            }
            $pageToken = $res->json('nextPageToken');
        } while ($pageToken);

        return $out;
    }

    public function ga4RunReport(?Connection $c, string $propertyId, array $body): array
    {
        return $this->post($c, "https://analyticsdata.googleapis.com/v1beta/properties/{$propertyId}:runReport", $body)->json();
    }

    /** Danh sách site trong Search Console (bỏ các site chỉ ở trạng thái chưa xác minh). */
    public function gscSites(?Connection $c): array
    {
        return collect($this->get($c, 'https://www.googleapis.com/webmasters/v3/sites')->json('siteEntry', []))
            ->reject(fn ($s) => ($s['permissionLevel'] ?? '') === 'siteUnverifiedUser')
            ->map(fn ($s) => ['id' => $s['siteUrl'], 'name' => $s['siteUrl']])
            ->values()->all();
    }

    public function gscQuery(?Connection $c, string $siteUrl, array $body): array
    {
        $url = 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($siteUrl).'/searchAnalytics/query';

        return $this->post($c, $url, $body)->json('rows', []);
    }

    private function get(?Connection $c, string $url, array $query = []): Response
    {
        return $this->handle(Http::withToken($this->token($c))->timeout(60)->retry(2, 1000, throw: false)->get($url, $query), $c);
    }

    private function post(?Connection $c, string $url, array $body): Response
    {
        return $this->handle(Http::withToken($this->token($c))->timeout(120)->retry(2, 1000, throw: false)->post($url, $body), $c);
    }

    private function handle(Response $res, ?Connection $c): Response
    {
        if ($res->successful()) {
            return $res;
        }

        $message = $res->json('error.message', $res->body());

        throw match ($res->status()) {
            401 => IntegrationException::reauth(),
            403 => IntegrationException::permission($c
                ? 'Tài khoản Google không có quyền: '.$message
                : 'Service Account '.$this->serviceAccount->email().' chưa được cấp quyền. Thêm email này làm Viewer trong GA4 hoặc làm người dùng trong Search Console.'),
            default => new IntegrationException("Google API lỗi {$res->status()}: {$message}"),
        };
    }
}
