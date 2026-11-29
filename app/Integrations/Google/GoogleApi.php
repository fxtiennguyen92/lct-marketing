<?php

namespace App\Integrations\Google;

use App\Integrations\HttpClient;
use App\Integrations\IntegrationException;
use Illuminate\Http\Client\Response;

/**
 * Gọi REST API của Google Analytics Data/Admin và Search Console bằng Service Account chung.
 */
class GoogleApi
{
    public function __construct(private ServiceAccount $serviceAccount) {}

    /** Danh sách property GA4 mà tài khoản truy cập được. */
    public function ga4Properties(): array
    {
        $out = [];
        $pageToken = null;
        do {
            $res = $this->get('https://analyticsadmin.googleapis.com/v1beta/accountSummaries', array_filter(['pageSize' => 200, 'pageToken' => $pageToken]));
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

    public function ga4RunReport(string $propertyId, array $body): array
    {
        return $this->post("https://analyticsdata.googleapis.com/v1beta/properties/{$propertyId}:runReport", $body)->json();
    }

    /** Danh sách site trong Search Console (bỏ các site chỉ ở trạng thái chưa xác minh). */
    public function gscSites(): array
    {
        return collect($this->get('https://www.googleapis.com/webmasters/v3/sites')->json('siteEntry', []))
            ->reject(fn ($s) => ($s['permissionLevel'] ?? '') === 'siteUnverifiedUser')
            ->map(fn ($s) => ['id' => $s['siteUrl'], 'name' => $s['siteUrl']])
            ->values()->all();
    }

    public function gscQuery(string $siteUrl, array $body): array
    {
        $url = 'https://www.googleapis.com/webmasters/v3/sites/'.rawurlencode($siteUrl).'/searchAnalytics/query';

        return $this->post($url, $body)->json('rows', []);
    }

    private function get(string $url, array $query = []): Response
    {
        $token = $this->serviceAccount->accessToken();

        return $this->handle(HttpClient::send(fn ($http) => $http->withToken($token)->get($url, $query), parse_url($url, PHP_URL_HOST)));
    }

    private function post(string $url, array $body): Response
    {
        $token = $this->serviceAccount->accessToken();

        return $this->handle(HttpClient::send(fn ($http) => $http->withToken($token)->post($url, $body), parse_url($url, PHP_URL_HOST)));
    }

    private function handle(Response $res): Response
    {
        if ($res->successful()) {
            return $res;
        }

        $message = $res->json('error.message', $res->body());

        throw match ($res->status()) {
            401 => IntegrationException::reauth('Google từ chối khoá Service Account. Kiểm tra lại file khoá trong Cài đặt.'),
            403 => IntegrationException::permission('Service Account '.$this->serviceAccount->email().' chưa được cấp quyền. Thêm email này làm Viewer trong GA4 hoặc làm người dùng trong Search Console.'),
            default => new IntegrationException("Google API lỗi {$res->status()}: {$message}"),
        };
    }
}
