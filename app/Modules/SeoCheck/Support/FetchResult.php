<?php

namespace App\Modules\SeoCheck\Support;

/**
 * Kết quả tải một link. status = 0 khi không kết nối được (error ghi lý do).
 */
class FetchResult
{
    /**
     * @param  array<string, string>  $headers  tên header viết thường → giá trị (nối bằng ", " nếu lặp)
     * @param  list<array{url: string, status: int}>  $redirects
     */
    public function __construct(
        public readonly string $url,
        public readonly int $status,
        public readonly array $headers = [],
        public readonly string $body = '',
        public readonly array $redirects = [],
        public readonly bool $truncated = false,
        public readonly ?string $error = null,
        public readonly int $elapsedMs = 0,
    ) {}

    public function ok(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    public function isHtml(): bool
    {
        $type = (string) $this->header('content-type');

        return $type === '' || str_contains($type, 'html');
    }
}
