<?php

namespace App\Integrations\Meta;

use App\Integrations\HttpClient;
use App\Integrations\IntegrationException;
use Illuminate\Http\Client\Response;

/**
 * Graph API cho Facebook Page và Instagram Business.
 */
class MetaApi
{
    private function base(): string
    {
        return 'https://graph.facebook.com/'.config('services.facebook.graph_version');
    }

    /**
     * Các Page mà token (System User hoặc token riêng) quản lý, kèm Page token
     * và tài khoản Instagram Business liên kết nếu có.
     */
    public function pages(string $token): array
    {
        $out = [];
        $params = [
            'fields' => 'id,name,access_token,instagram_business_account{id,username,followers_count}',
            'limit' => 100,
            'access_token' => $token,
        ];
        foreach ($this->paginate('/me/accounts', $params) as $page) {
            $out[] = $page;
        }

        return $out;
    }

    /** GET với xử lý lỗi. */
    public function get(string $path, array $params): array
    {
        return $this->call('get', $path, $params);
    }

    /** Duyệt qua tất cả các trang kết quả. */
    public function paginate(string $path, array $params, int $maxPages = 20): \Generator
    {
        $res = $this->call('get', $path, $params);
        $pages = 0;
        while (true) {
            foreach ($res['data'] ?? [] as $row) {
                yield $row;
            }
            $next = $res['paging']['next'] ?? null;
            if (! $next || ++$pages >= $maxPages) {
                break;
            }
            $res = $this->handle(HttpClient::send(fn ($http) => $http->get($next), 'Meta (graph.facebook.com)'));
        }
    }

    private function call(string $method, string $path, array $params): array
    {
        return $this->handle(HttpClient::send(fn ($http) => $http->{$method}($this->base().$path, $params), 'Meta (graph.facebook.com)'));
    }

    private function handle(Response $res): array
    {
        if ($res->successful()) {
            return $res->json() ?? [];
        }

        $err = $res->json('error', []);
        $message = $err['message'] ?? $res->body();
        $code = (int) ($err['code'] ?? 0);

        // 190: token hết hạn/không hợp lệ; 10, 200-299: thiếu quyền
        if ($code === 190) {
            throw IntegrationException::reauth();
        }
        if ($code === 10 || ($code >= 200 && $code < 300)) {
            throw IntegrationException::permission('Thiếu quyền Meta: '.$message);
        }

        throw new IntegrationException("Meta API lỗi ({$code}): {$message}");
    }
}
