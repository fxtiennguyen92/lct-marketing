<?php

namespace App\Integrations\Meta;

use App\Integrations\IntegrationException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Graph API cho Facebook Page và Instagram Business.
 */
class MetaApi
{
    private function base(): string
    {
        return 'https://graph.facebook.com/'.config('services.facebook.graph_version');
    }

    public function authorizationUrl(string $state): string
    {
        return 'https://www.facebook.com/'.config('services.facebook.graph_version').'/dialog/oauth?'.http_build_query([
            'client_id' => config('services.facebook.app_id'),
            'redirect_uri' => config('services.facebook.redirect'),
            'state' => $state,
            'scope' => implode(',', config('services.facebook.scopes')),
            'response_type' => 'code',
        ]);
    }

    /** Đổi code lấy token người dùng dài hạn (~60 ngày). */
    public function exchangeCode(string $code): array
    {
        $short = $this->call('get', '/oauth/access_token', [
            'client_id' => config('services.facebook.app_id'),
            'client_secret' => config('services.facebook.app_secret'),
            'redirect_uri' => config('services.facebook.redirect'),
            'code' => $code,
        ]);

        $long = $this->call('get', '/oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('services.facebook.app_id'),
            'client_secret' => config('services.facebook.app_secret'),
            'fb_exchange_token' => $short['access_token'],
        ]);

        $me = $this->call('get', '/me', ['fields' => 'id,name', 'access_token' => $long['access_token']]);

        return [
            'access_token' => $long['access_token'],
            'expires_in' => $long['expires_in'] ?? null,
            'id' => $me['id'] ?? null,
            'name' => $me['name'] ?? null,
        ];
    }

    /**
     * Các Page người dùng quản lý, kèm Page token (không hết hạn khi lấy từ token dài hạn)
     * và tài khoản Instagram Business liên kết nếu có.
     */
    public function pages(string $userToken): array
    {
        $out = [];
        $params = [
            'fields' => 'id,name,access_token,instagram_business_account{id,username,followers_count}',
            'limit' => 100,
            'access_token' => $userToken,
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
            $res = $this->handle(Http::timeout(60)->retry(2, 1000, throw: false)->get($next));
        }
    }

    private function call(string $method, string $path, array $params): array
    {
        return $this->handle(Http::timeout(60)->retry(2, 1000, throw: false)->{$method}($this->base().$path, $params));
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
