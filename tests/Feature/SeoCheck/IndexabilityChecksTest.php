<?php

namespace Tests\Feature\SeoCheck;

use App\Modules\SeoCheck\Models\SeoCheck;
use App\Modules\SeoCheck\Support\EngineVerdict;
use App\Modules\SeoCheck\Support\HostResolver;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Các tiêu chí thêm theo feedback: snippet, soft 404, chuyển hướng, canonical, lastmod, schema khớp nội dung, giới hạn điểm. */
class IndexabilityChecksTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC = 'http://check-seo.licortech.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(HostResolver::class, new FakeResolver);
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Http::preventStrayRequests();
    }

    private function home(string $head = '', string $body = ''): string
    {
        $text = str_repeat('Chúng tôi lắp máy lọc nước RO chính hãng tại Hà Nội, bảo hành ba năm. ', 20);

        return "<!doctype html><html><head><title>Shop ABC – Máy lọc nước Hà Nội</title><meta name=\"viewport\" content=\"width=device-width\"><link rel=\"canonical\" href=\"https://shopabc.vn/\">{$head}</head><body><main><h1>Máy lọc nước</h1><p>{$text}</p>{$body}</main></body></html>";
    }

    /** @param  array<string, mixed>  $routes  url => [body, status, headers] */
    private function fake(array $routes): void
    {
        Http::fake(function (Request $request) use ($routes) {
            [$body, $status, $headers] = $routes[$request->url()] ?? ['', 404, []];

            return Http::response($body, $status, $headers + ['Content-Type' => 'text/html']);
        });
    }

    private function runCheck(string $url, string $mode): SeoCheck
    {
        $this->post(self::PUBLIC.'/checks', ['url' => $url, 'mode' => $mode]);
        $check = SeoCheck::latest('id')->firstOrFail();
        foreach ($check->steps as $step) {
            $this->postJson(self::PUBLIC."/checks/{$check->uuid}/steps/{$step}")->assertOk();
        }

        return $check->fresh();
    }

    private function find(SeoCheck $check, string $id): array
    {
        return collect($check->checks())->firstWhere('id', $id) ?? $this->fail("Không có tiêu chí {$id}");
    }

    public function test_nosnippet_excludes_from_google_ai_and_caps_score(): void
    {
        $this->fake(['https://shopabc.vn/' => [$this->home('<meta name="robots" content="index, nosnippet">'), 200, []]]);
        $check = $this->runCheck('shopabc.vn', 'site');

        $this->assertSame('fail', $this->find($check, 'snippet')['status']);
        $this->assertSame('pass', $this->find($check, 'noindex')['status']);
        $this->assertSame('blocked', EngineVerdict::evaluate($check->checks())['google']['status']);
        $this->assertLessThanOrEqual(30, $check->score);
    }

    public function test_snippet_rules_from_header_and_partial_limits(): void
    {
        $this->fake(['https://shopabc.vn/' => [$this->home(), 200, ['X-Robots-Tag' => 'max-snippet:0']]]);
        $this->assertSame('fail', $this->find($this->runCheck('shopabc.vn', 'site'), 'snippet')['status']);
    }

    public function test_small_max_snippet_is_a_warning(): void
    {
        $this->fake(['https://shopabc.vn/' => [$this->home('<meta name="robots" content="max-snippet:20">'), 200, []]]);
        $this->assertSame('warn', $this->find($this->runCheck('shopabc.vn', 'site'), 'snippet')['status']);
    }

    public function test_data_nosnippet_over_most_of_the_content(): void
    {
        $hidden = '<div data-nosnippet>'.str_repeat('Nội dung bị giấu khỏi snippet của Google. ', 60).'</div>';
        $this->fake(['https://shopabc.vn/' => [$this->home('', $hidden), 200, []]]);

        $snippet = $this->find($this->runCheck('shopabc.vn', 'site'), 'snippet');
        $this->assertSame('warn', $snippet['status']);
        $this->assertStringContainsString('data-nosnippet', $snippet['title']);
    }

    public function test_soft_404_article(): void
    {
        $this->fake(['https://shopabc.vn/bai-cu' => ['<html><head><title>404 - Không tìm thấy trang</title></head><body><h1>Không tìm thấy</h1></body></html>', 200, []]]);
        $check = $this->runCheck('https://shopabc.vn/bai-cu', 'article');

        $status = $this->find($check, 'page_status');
        $this->assertSame('fail', $status['status']);
        $this->assertStringContainsString('soft 404', $status['title']);
        $this->assertSame('blocked', EngineVerdict::evaluate($check->checks())['google']['status']);
    }

    public function test_redirect_chain_and_canonical_to_noindex_page(): void
    {
        $article = str_replace('https://shopabc.vn/', 'https://shopabc.vn/ban-goc', $this->home());
        $this->fake([
            'http://shopabc.vn/bai' => ['', 301, ['Location' => 'https://shopabc.vn/bai']],
            'https://shopabc.vn/bai' => ['', 301, ['Location' => 'https://shopabc.vn/bai/']],
            'https://shopabc.vn/bai/' => [$article, 200, []],
            'https://shopabc.vn/ban-goc' => ['<html><head><meta name="robots" content="noindex"></head><body>x</body></html>', 200, []],
        ]);
        $check = $this->runCheck('http://shopabc.vn/bai', 'article');

        $this->assertSame('warn', $this->find($check, 'redirects')['status']);
        $canonical = $this->find($check, 'canonical');
        $this->assertSame('fail', $canonical['status']);
        $this->assertStringContainsString('noindex', $canonical['title']);
    }

    public function test_sitemap_with_identical_lastmod_is_not_trusted(): void
    {
        $urls = '';
        foreach (range(1, 6) as $i) {
            $urls .= "<url><loc>https://shopabc.vn/p{$i}</loc><lastmod>2026-12-14T10:00:00+00:00</lastmod></url>";
        }
        $this->fake([
            'https://shopabc.vn/' => [$this->home(), 200, []],
            'https://shopabc.vn/robots.txt' => ["User-agent: *\nAllow: /\nSitemap: https://shopabc.vn/sitemap.xml", 200, ['Content-Type' => 'text/plain']],
            'https://shopabc.vn/sitemap.xml' => ['<?xml version="1.0"?><urlset>'.$urls.'</urlset>', 200, ['Content-Type' => 'application/xml']],
        ]);

        $sitemap = $this->find($this->runCheck('shopabc.vn', 'site'), 'sitemap');
        $this->assertSame('warn', $sitemap['status']);
        $this->assertStringContainsString('lastmod', $sitemap['title']);
    }

    public function test_schema_that_does_not_match_the_visible_page(): void
    {
        $page = '<!doctype html><html><head><title>Cách chọn máy lọc nước</title><meta name="viewport" content="width=device-width">'
            .'<script type="application/ld+json">{"@type":"BlogPosting","headline":"Top 10 điều hòa giá rẻ nhất","author":{"@type":"Person","name":"Trần Thị B"},"datePublished":"2026-01-05"}</script>'
            .'</head><body><article><h1>Cách chọn máy lọc nước</h1><p>Đăng ngày 20/03/2026</p><p>'.str_repeat('Nội dung bài. ', 100).'</p></article></body></html>';
        $this->fake(['https://shopabc.vn/blog/chon-may' => [$page, 200, []]]);

        $consistency = $this->find($this->runCheck('https://shopabc.vn/blog/chon-may', 'article'), 'schema_consistency');
        $this->assertSame('warn', $consistency['status']);
        $this->assertStringContainsString('Tiêu đề trong schema', $consistency['detail']);
        $this->assertStringContainsString('Trần Thị B', $consistency['detail']);
        $this->assertStringContainsString('20/03/2026', $consistency['detail']);
    }

    public function test_raw_html_counts_main_content_only(): void
    {
        $menu = '<nav>'.str_repeat('<a href="/x">Danh mục sản phẩm rất dài</a> ', 80).'</nav>';
        $page = '<!doctype html><html><head><title>Shop ABC – trang chủ</title></head><body>'.$menu.'<main><h1>Shop</h1><p>Xin chào.</p></main><footer>'.str_repeat('Địa chỉ cửa hàng. ', 50).'</footer></body></html>';
        $this->fake(['https://shopabc.vn/' => [$page, 200, []]]);

        $this->assertSame('warn', $this->find($this->runCheck('shopabc.vn', 'site'), 'raw_html')['status']);
    }

    public function test_new_bots_are_checked_in_robots(): void
    {
        $this->fake([
            'https://shopabc.vn/' => [$this->home(), 200, []],
            'https://shopabc.vn/robots.txt' => ["User-agent: Applebot\nDisallow: /\n", 200, ['Content-Type' => 'text/plain']],
        ]);
        $robots = $this->find($this->runCheck('shopabc.vn', 'site'), 'robots_search_bots');
        $this->assertSame('fail', $robots['status']);
        $this->assertStringContainsString('Applebot', $robots['detail']);
        $this->assertContains('DuckAssistBot', array_column($robots['items'], 'label'));
    }
}
