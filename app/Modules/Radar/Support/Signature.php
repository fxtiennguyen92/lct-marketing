<?php

namespace App\Modules\Radar\Support;

/**
 * Chữ ký HMAC-SHA256 cho request giữa radar và web.
 *
 * Chuỗi được ký: "{timestamp}\n{METHOD}\n{endpoint}\n{sha256(body)}"
 *   endpoint: phần đường dẫn sau /radar-api, ví dụ "/config", "/raw-items"
 * Header: X-Radar-Timestamp, X-Radar-Signature (hex)
 *
 * Radar (Python) dùng đúng công thức này — có test chung một bộ giá trị mẫu ở cả hai repo.
 */
class Signature
{
    public static function canonical(string $timestamp, string $method, string $endpoint, string $body): string
    {
        $endpoint = '/'.ltrim($endpoint, '/');

        return $timestamp."\n".strtoupper($method)."\n".$endpoint."\n".hash('sha256', $body);
    }

    public static function sign(string $secret, string $timestamp, string $method, string $endpoint, string $body): string
    {
        return hash_hmac('sha256', self::canonical($timestamp, $method, $endpoint, $body), $secret);
    }

    public static function verify(string $secret, string $timestamp, string $method, string $endpoint, string $body, string $signature, int $tolerance, ?int $now = null): bool
    {
        if ($secret === '' || ! ctype_digit($timestamp) || abs(($now ?? time()) - (int) $timestamp) > $tolerance) {
            return false;
        }

        return hash_equals(self::sign($secret, $timestamp, $method, $endpoint, $body), strtolower($signature));
    }
}
