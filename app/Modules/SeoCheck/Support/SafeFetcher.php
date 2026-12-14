<?php

namespace App\Modules\SeoCheck\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tải trang do người lạ nhập vào một cách an toàn (chống SSRF):
 * - chỉ http/https, cổng 80/443, không có user:pass trong link
 * - phân giải DNS và từ chối mọi IP nội bộ, loopback, link-local, metadata cloud (169.254.169.254)…
 * - ghim IP đã kiểm tra vào kết nối (CURLOPT_RESOLVE) để không bị đổi DNS giữa chừng
 * - tự đi theo chuyển hướng, kiểm tra lại ở từng bước, tối đa max_redirects lần
 * - giới hạn thời gian và dung lượng tải
 */
class SafeFetcher
{
    /** Dải IP cấm (ngoài các dải FILTER_FLAG_NO_PRIV_RANGE/NO_RES_RANGE đã chặn) */
    private const BLOCKED_CIDRS = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24',
        '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', 'fc00::/7', 'fe80::/10', 'ff00::/8', '2001:db8::/32',
    ];

    public function __construct(private HostResolver $resolver) {}

    /**
     * Chuẩn hoá link người dùng nhập: thêm https:// nếu thiếu, bỏ #fragment, tên miền viết thường.
     *
     * @throws UnsafeUrlException
     */
    public static function normalize(string $input): string
    {
        $input = trim($input);
        if ($input === '') {
            throw new UnsafeUrlException('Hãy nhập địa chỉ website.');
        }
        if (! preg_match('~^[a-z][a-z0-9+.-]*://~i', $input)) {
            $input = 'https://'.$input;
        }

        $parts = parse_url($input);
        if ($parts === false || empty($parts['host'])) {
            throw new UnsafeUrlException('Địa chỉ không hợp lệ.');
        }

        $scheme = strtolower($parts['scheme'] ?? '');
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrlException('Chỉ hỗ trợ địa chỉ bắt đầu bằng http:// hoặc https://.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('Địa chỉ không được chứa tên đăng nhập hoặc mật khẩu.');
        }

        $host = strtolower(rtrim($parts['host'], '.'));
        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $host)) {
            $host = idn_to_ascii($host, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46) ?: $host;
        }
        if (! str_contains($host, '.') && ! filter_var(trim($host, '[]'), FILTER_VALIDATE_IP)) {
            throw new UnsafeUrlException('Địa chỉ phải là một tên miền đầy đủ, ví dụ: tenmien.vn');
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';
        $path = $parts['path'] ?? '/';
        $query = isset($parts['query']) ? '?'.$parts['query'] : '';

        return "{$scheme}://{$host}{$port}".($path === '' ? '/' : $path).$query;
    }

    /**
     * Kiểm tra link có được phép tải không. Trả về [host, port, ip] để ghim kết nối.
     *
     * @return array{0: string, 1: int, 2: string}
     *
     * @throws UnsafeUrlException
     */
    public function assertAllowed(string $url): array
    {
        $parts = parse_url($url);
        $scheme = strtolower($parts['scheme'] ?? '');
        $host = strtolower(trim($parts['host'] ?? '', '[]'));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            throw new UnsafeUrlException('Chỉ hỗ trợ địa chỉ http:// hoặc https://.');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('Địa chỉ không được chứa tên đăng nhập hoặc mật khẩu.');
        }

        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, [80, 443], true)) {
            throw new UnsafeUrlException('Chỉ hỗ trợ cổng 80 và 443.');
        }
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw new UnsafeUrlException('Không kiểm tra được địa chỉ nội bộ.');
        }

        $ips = $this->resolver->resolve($host);
        if ($ips === []) {
            throw new UnsafeUrlException("Không tìm thấy tên miền {$host}. Kiểm tra lại chính tả.");
        }
        foreach ($ips as $ip) {
            if (! self::isPublicIp($ip)) {
                throw new UnsafeUrlException('Không kiểm tra được địa chỉ nội bộ.');
            }
        }

        return [$host, $port, $ips[0]];
    }

    public static function isPublicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }

        // IPv4 nằm trong IPv6 (::ffff:a.b.c.d, NAT64 64:ff9b::a.b.c.d): xét phần IPv4
        $packed = inet_pton($ip);
        if (strlen($packed) === 16) {
            $prefix = substr($packed, 0, 12);
            if ($prefix === str_repeat("\0", 10)."\xff\xff" || $prefix === "\x00\x64\xff\x9b".str_repeat("\0", 8)) {
                return self::isPublicIp(inet_ntop(substr($packed, 12)));
            }
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }

        foreach (self::BLOCKED_CIDRS as $cidr) {
            if (self::inCidr($packed, $cidr)) {
                return false;
            }
        }

        return true;
    }

    private static function inCidr(string $packedIp, string $cidr): bool
    {
        [$net, $bits] = explode('/', $cidr);
        $packedNet = inet_pton($net);
        if (strlen($packedNet) !== strlen($packedIp)) {
            return false;
        }
        $bits = (int) $bits;
        $bytes = intdiv($bits, 8);
        if (substr($packedIp, 0, $bytes) !== substr($packedNet, 0, $bytes)) {
            return false;
        }
        $rest = $bits % 8;
        if ($rest === 0) {
            return true;
        }
        $mask = (0xFF << (8 - $rest)) & 0xFF;

        return (ord($packedIp[$bytes]) & $mask) === (ord($packedNet[$bytes]) & $mask);
    }

    /**
     * Tải link, tự đi theo chuyển hướng. Lỗi mạng trả về FetchResult status 0; link không an toàn thì ném UnsafeUrlException.
     *
     * @param  array{user_agent?: string, timeout?: int, max_bytes?: int, follow?: bool, accept?: string}  $options
     *
     * @throws UnsafeUrlException
     */
    public function fetch(string $url, array $options = []): FetchResult
    {
        $config = config('seocheck.fetch');
        $userAgent = $options['user_agent'] ?? $config['user_agent'];
        $timeout = $options['timeout'] ?? $config['timeout'];
        $maxBytes = $options['max_bytes'] ?? $config['max_bytes'];
        $follow = $options['follow'] ?? true;
        $maxRedirects = $follow ? $config['max_redirects'] : 0;

        $started = microtime(true);
        $redirects = [];
        $current = $url;

        for ($hop = 0; ; $hop++) {
            [$host, $port, $ip] = $this->assertAllowed($current);
            $pin = $host.':'.$port.':'.(str_contains($ip, ':') ? "[{$ip}]" : $ip);

            try {
                $response = Http::withHeaders([
                    'User-Agent' => $userAgent,
                    'Accept' => $options['accept'] ?? 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'vi-VN,vi;q=0.9,en;q=0.8',
                ])->connectTimeout($config['connect_timeout'])->timeout($timeout)->withOptions([
                    'allow_redirects' => false,
                    'http_errors' => false,
                    'stream' => true,
                    'curl' => [CURLOPT_RESOLVE => [$pin]],
                ])->get($current);
            } catch (ConnectionException $e) {
                return new FetchResult($current, 0, redirects: $redirects, error: self::connectionError($e), elapsedMs: self::ms($started));
            } catch (Throwable $e) {
                return new FetchResult($current, 0, redirects: $redirects, error: 'Không tải được trang: '.mb_strimwidth($e->getMessage(), 0, 160, '…'), elapsedMs: self::ms($started));
            }

            $status = $response->status();
            $headers = [];
            foreach ($response->headers() as $name => $values) {
                $headers[strtolower($name)] = implode(', ', (array) $values);
            }

            $location = $headers['location'] ?? null;
            if ($status >= 300 && $status < 400 && $location !== null && $hop < $maxRedirects) {
                $redirects[] = ['url' => $current, 'status' => $status];
                $current = self::resolveUrl($current, $location);

                continue;
            }

            [$body, $truncated] = self::readBody($response, $maxBytes);

            return new FetchResult($current, $status, $headers, $body, $redirects, $truncated, elapsedMs: self::ms($started));
        }
    }

    /** @return array{0: string, 1: bool} */
    private static function readBody($response, int $maxBytes): array
    {
        try {
            $stream = $response->toPsrResponse()->getBody();
            $body = '';
            while (! $stream->eof() && strlen($body) < $maxBytes) {
                $chunk = $stream->read(min(65536, $maxBytes - strlen($body)));
                if ($chunk === '') {
                    break;
                }
                $body .= $chunk;
            }

            return [$body, ! $stream->eof()];
        } catch (Throwable) {
            return [substr((string) $response->body(), 0, $maxBytes), false];
        }
    }

    /** Ghép link tương đối (Location, href) với link gốc. */
    public static function resolveUrl(string $base, string $relative): string
    {
        $relative = trim($relative);
        if (preg_match('~^[a-z][a-z0-9+.-]*:~i', $relative)) {
            return $relative;
        }
        $b = parse_url($base);
        $scheme = $b['scheme'] ?? 'https';
        $authority = ($b['host'] ?? '').(isset($b['port']) ? ':'.$b['port'] : '');
        if (str_starts_with($relative, '//')) {
            return $scheme.':'.$relative;
        }
        if (str_starts_with($relative, '/')) {
            return "{$scheme}://{$authority}{$relative}";
        }
        if (str_starts_with($relative, '?')) {
            return "{$scheme}://{$authority}".($b['path'] ?? '/').$relative;
        }
        $dir = preg_replace('~/[^/]*$~', '/', $b['path'] ?? '/');

        return "{$scheme}://{$authority}{$dir}{$relative}";
    }

    private static function connectionError(ConnectionException $e): string
    {
        $message = $e->getMessage();

        return match (true) {
            str_contains($message, 'timed out'), str_contains($message, 'Timeout') => 'Website phản hồi quá chậm (hết thời gian chờ).',
            str_contains($message, 'SSL'), str_contains($message, 'certificate') => 'Lỗi chứng chỉ SSL (https) của website.',
            str_contains($message, 'resolve') => 'Không tìm thấy tên miền.',
            default => 'Không kết nối được tới website.',
        };
    }

    private static function ms(float $started): int
    {
        return (int) ((microtime(true) - $started) * 1000);
    }
}
