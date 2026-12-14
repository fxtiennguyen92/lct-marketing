<?php

namespace Tests\Feature\SeoCheck;

use App\Modules\SeoCheck\Support\HostResolver;
use App\Modules\SeoCheck\Support\SafeFetcher;
use App\Modules\SeoCheck\Support\UnsafeUrlException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SafeFetcherTest extends TestCase
{
    private FakeResolver $resolver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resolver = new FakeResolver;
        $this->app->instance(HostResolver::class, $this->resolver);
        Http::preventStrayRequests();
    }

    private function fetcher(): SafeFetcher
    {
        return $this->app->make(SafeFetcher::class);
    }

    public function test_normalize_adds_scheme_and_lowercases_host(): void
    {
        $this->assertSame('https://example.vn/', SafeFetcher::normalize('  Example.VN '));
        $this->assertSame('https://example.vn/blog?a=1', SafeFetcher::normalize('https://EXAMPLE.vn/blog?a=1#top'));
        $this->assertSame('http://example.vn/', SafeFetcher::normalize('http://example.vn'));
    }

    public function test_normalize_rejects_bad_input(): void
    {
        foreach (['', 'ftp://example.vn/', 'file:///etc/passwd', 'javascript:alert(1)', 'https://user:pass@example.vn/', 'localhost', 'intranet'] as $input) {
            try {
                SafeFetcher::normalize($input);
                $this->fail("Không chặn: {$input}");
            } catch (UnsafeUrlException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_private_and_special_ips_are_blocked(): void
    {
        foreach (['127.0.0.1', '10.1.2.3', '172.16.5.4', '192.168.1.1', '169.254.169.254', '100.64.0.1', '0.0.0.0', '::1', 'fd00::1', 'fe80::1', '::ffff:127.0.0.1', '::ffff:10.0.0.1', '64:ff9b::a00:1'] as $ip) {
            $this->assertFalse(SafeFetcher::isPublicIp($ip), $ip);
        }
        foreach (['93.184.216.34', '8.8.8.8', '2606:4700:4700::1111'] as $ip) {
            $this->assertTrue(SafeFetcher::isPublicIp($ip), $ip);
        }
    }

    public function test_assert_allowed_blocks_internal_targets(): void
    {
        $this->resolver->map['evil.example'] = ['93.184.216.34', '10.0.0.5'];
        $this->resolver->map['metadata.example'] = ['169.254.169.254'];
        $this->resolver->map['missing.example'] = [];

        foreach (['http://127.0.0.1/', 'http://[::1]/', 'https://evil.example/', 'https://metadata.example/', 'https://missing.example/', 'https://example.vn:8080/', 'https://app.localhost/', 'https://printer.local/'] as $url) {
            try {
                $this->fetcher()->assertAllowed($url);
                $this->fail("Không chặn: {$url}");
            } catch (UnsafeUrlException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(['example.vn', 443, '93.184.216.34'], $this->fetcher()->assertAllowed('https://example.vn/'));
    }

    public function test_redirect_to_internal_address_is_blocked(): void
    {
        $this->resolver->map['internal.example'] = ['192.168.0.10'];
        Http::fake([
            'https://example.vn/*' => Http::response('', 302, ['Location' => 'http://internal.example/admin']),
        ]);

        $this->expectException(UnsafeUrlException::class);
        $this->fetcher()->fetch('https://example.vn/');
    }

    public function test_follows_redirects_and_truncates_large_bodies(): void
    {
        config(['seocheck.fetch.max_bytes' => 1000]);
        Http::fake([
            'http://example.vn/*' => Http::response('', 301, ['Location' => 'https://example.vn/']),
            'https://example.vn/*' => Http::response(str_repeat('a', 5000), 200, ['Content-Type' => 'text/html']),
        ]);

        $res = $this->fetcher()->fetch('http://example.vn/');

        $this->assertSame(200, $res->status);
        $this->assertSame('https://example.vn/', $res->url);
        $this->assertCount(1, $res->redirects);
        $this->assertSame(1000, strlen($res->body));
        $this->assertTrue($res->truncated);
    }

    public function test_too_many_redirects_stop(): void
    {
        config(['seocheck.fetch.max_redirects' => 2]);
        Http::fake(['https://example.vn/*' => Http::response('', 302, ['Location' => '/loop'])]);

        $res = $this->fetcher()->fetch('https://example.vn/');

        $this->assertSame(302, $res->status);
        $this->assertCount(2, $res->redirects);
    }

    public function test_resolve_url(): void
    {
        $this->assertSame('https://a.vn/x', SafeFetcher::resolveUrl('https://a.vn/blog/post', '/x'));
        $this->assertSame('https://a.vn/blog/y', SafeFetcher::resolveUrl('https://a.vn/blog/post', 'y'));
        $this->assertSame('https://b.vn/z', SafeFetcher::resolveUrl('https://a.vn/', '//b.vn/z'));
        $this->assertSame('http://c.vn/', SafeFetcher::resolveUrl('https://a.vn/', 'http://c.vn/'));
    }
}
