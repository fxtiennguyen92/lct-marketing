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

class SiteAuditFlowTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC = 'http://check-seo.licortech.com';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(HostResolver::class, new FakeResolver(['intranet.example' => ['10.0.0.1']]));
        $this->withoutMiddleware(VerifyCsrfToken::class);
        Http::preventStrayRequests();
    }

    private function goodHome(): string
    {
        $text = str_repeat('Chúng tôi cung cấp máy lọc nước RO chính hãng cho gia đình tại Hà Nội. ', 20);

        return <<<HTML
<!doctype html><html lang="vi"><head>
<meta name="viewport" content="width=device-width, initial-scale=1">
<link rel="canonical" href="https://shopabc.vn/">
<title>Shop ABC – Máy lọc nước chính hãng tại Hà Nội</title>
<meta name="description" content="Shop ABC bán và lắp đặt máy lọc nước RO, Nano chính hãng cho gia đình và văn phòng tại Hà Nội, bảo hành 3 năm.">
<script type="application/ld+json">{"@context":"https://schema.org","@graph":[{"@type":"Organization","name":"Shop ABC","sameAs":["https://facebook.com/shopabc"]},{"@type":"FAQPage"}]}</script>
</head><body><h1>Máy lọc nước chính hãng</h1><p>{$text}</p>
<a href="/gioi-thieu">Giới thiệu</a> <a href="/lien-he">Liên hệ</a> <a href="/chinh-sach-bao-mat">Chính sách bảo mật</a>
</body></html>
HTML;
    }

    private function fakeSite(string $robots, ?callable $homeFor = null): void
    {
        $home = $this->goodHome();
        Http::fake(function (Request $request) use ($robots, $home, $homeFor) {
            $url = $request->url();
            $ua = $request->header('User-Agent')[0] ?? '';

            return match (true) {
                $url === 'http://shopabc.vn/' => Http::response('', 301, ['Location' => 'https://shopabc.vn/']),
                $url === 'https://shopabc.vn/robots.txt' => Http::response($robots, 200, ['Content-Type' => 'text/plain']),
                $url === 'https://shopabc.vn/sitemap.xml' => Http::response('<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://shopabc.vn/</loc><lastmod>'.now()->subDays(3)->toAtomString().'</lastmod></url><url><loc>https://shopabc.vn/a</loc></url></urlset>', 200, ['Content-Type' => 'application/xml']),
                $url === 'https://shopabc.vn/' => $homeFor ? $homeFor($ua, $home) : Http::response($home, 200, ['Content-Type' => 'text/html; charset=utf-8']),
                default => Http::response('not found', 404),
            };
        });
    }

    private function runAll(SeoCheck $check): SeoCheck
    {
        foreach ($check->steps as $step) {
            $this->postJson(self::PUBLIC."/checks/{$check->uuid}/steps/{$step}")->assertOk();
        }

        return $check->fresh();
    }

    private function find(SeoCheck $check, string $id): array
    {
        return collect($check->checks())->firstWhere('id', $id) ?? $this->fail("Không có tiêu chí {$id}");
    }

    public function test_healthy_site_scores_high(): void
    {
        $this->fakeSite("User-agent: *\nAllow: /\nSitemap: https://shopabc.vn/sitemap.xml\n");

        $this->post(self::PUBLIC.'/checks', ['url' => 'ShopABC.vn/san-pham?x=1', 'mode' => 'site'])->assertRedirect();
        $check = SeoCheck::firstOrFail();
        $this->assertSame('https://shopabc.vn/', $check->url);
        $this->get(self::PUBLIC.'/r/'.$check->uuid)->assertOk()->assertSee('Đang kiểm tra')->assertSee('noindex, nofollow', false);

        $check = $this->runAll($check);

        $this->assertTrue($check->isDone());
        $this->assertSame(100, $check->score);
        foreach (['https', 'noindex', 'snippet', 'redirects', 'canonical', 'viewport', 'raw_html', 'title', 'meta_description', 'h1', 'organization_schema', 'trust_pages', 'robots_file', 'robots_search_bots', 'sitemap', 'bot_access'] as $id) {
            $this->assertSame('pass', $this->find($check, $id)['status'], $id);
        }
        $this->assertSame('info', $this->find($check, 'faq_schema')['status']);

        $this->get(self::PUBLIC.'/r/'.$check->uuid)->assertOk()->assertSee('100')->assertSee('Có sitemap')->assertDontSee('Đang kiểm tra');
    }

    public function test_blocking_robots_and_firewall_are_reported(): void
    {
        $this->fakeSite(
            "User-agent: OAI-SearchBot\nDisallow: /\n\nUser-agent: GPTBot\nDisallow: /\n\nUser-agent: *\nAllow: /\n",
            fn (string $ua, string $home) => str_contains($ua, 'PerplexityBot')
                ? Http::response('<html><head><title>Just a moment...</title></head><body>cf-chl</body></html>', 403)
                : Http::response($home, 200, ['Content-Type' => 'text/html']),
        );

        $this->post(self::PUBLIC.'/checks', ['url' => 'shopabc.vn']);
        $check = $this->runAll(SeoCheck::firstOrFail());

        $robots = $this->find($check, 'robots_search_bots');
        $this->assertSame('fail', $robots['status']);
        $this->assertStringContainsString('OAI-SearchBot', $robots['detail']);
        $this->assertStringContainsString('GPTBot', $this->find($check, 'robots_training_bots')['detail']);

        $access = $this->find($check, 'bot_access');
        $this->assertSame('fail', $access['status']);
        $this->assertStringContainsString('PerplexityBot', $access['detail']);

        $this->assertSame('pass', $this->find($check, 'sitemap')['status']); // chưa khai báo trong robots.txt: chỉ ghi chú
        $this->assertStringContainsString('Chưa khai báo trong robots.txt', $this->find($check, 'sitemap')['detail']);

        // Chặn riêng ChatGPT: ChatGPT bị loại nhưng Google vẫn đủ điều kiện, điểm không bị giới hạn
        $verdicts = EngineVerdict::evaluate($check->checks());
        $this->assertSame('blocked', $verdicts['chatgpt']['status']);
        $this->assertSame('ok', $verdicts['google']['status']);
        $this->assertSame('risk', $verdicts['perplexity']['status']); // tường lửa
        $this->assertFalse($check->meta()['score_capped']);
        $this->assertLessThan(80, $check->score);
    }

    public function test_js_shell_noindex_and_missing_robots(): void
    {
        $shell = '<!doctype html><html><head><title>App</title><meta name="robots" content="noindex"></head><body><div id="root"></div><script src="/app.js"></script></body></html>';
        Http::fake(function (Request $request) use ($shell) {
            return match ($request->url()) {
                'https://spa.vn/' => Http::response($shell, 200, ['Content-Type' => 'text/html']),
                'http://spa.vn/' => Http::response($shell, 200, ['Content-Type' => 'text/html']),
                default => Http::response('<html><body>Không tìm thấy</body></html>', 404, ['Content-Type' => 'text/html']),
            };
        });

        $this->post(self::PUBLIC.'/checks', ['url' => 'spa.vn']);
        $check = $this->runAll(SeoCheck::firstOrFail());

        $this->assertSame('fail', $this->find($check, 'noindex')['status']);
        $this->assertSame('warn', $this->find($check, 'raw_html')['status']); // theo nghiên cứu, không phải tài liệu chính thức
        $this->assertSame('warn', $this->find($check, 'https')['status']);
        $this->assertSame('info', $this->find($check, 'robots_file')['status']); // Google: thiếu robots.txt không phải lỗi
        $this->assertSame('pass', $this->find($check, 'robots_search_bots')['status']);
        $this->assertSame('warn', $this->find($check, 'sitemap')['status']);
        $this->assertSame('warn', $this->find($check, 'trust_pages')['status']);
        $this->assertSame('warn', $this->find($check, 'viewport')['status']);

        // noindex: bị loại khỏi Google và Bing → điểm bị giới hạn
        $verdicts = EngineVerdict::evaluate($check->checks());
        $this->assertSame('blocked', $verdicts['google']['status']);
        $this->assertSame('blocked', $verdicts['bing']['status']);
        $this->assertLessThanOrEqual(30, $check->score);
        $this->assertTrue($check->meta()['score_capped']);
        $this->get(self::PUBLIC.'/r/'.$check->uuid)->assertSee('Điểm bị giới hạn tối đa 30')->assertSee('Bị loại');
    }

    public function test_robots_429_is_a_failure_like_server_errors(): void
    {
        Http::fake(function (Request $request) {
            if ($request->url() === 'https://shopabc.vn/robots.txt') {
                return Http::response('Too many requests', 429);
            }

            return Http::response($this->goodHome(), 200, ['Content-Type' => 'text/html']);
        });

        $this->post(self::PUBLIC.'/checks', ['url' => 'shopabc.vn', 'mode' => 'site']);
        $check = $this->runAll(SeoCheck::firstOrFail());

        $robots = $this->find($check, 'robots_file');
        $this->assertSame('fail', $robots['status']);
        $this->assertStringContainsString('429', $robots['detail']);
    }

    public function test_unreachable_site_still_finishes(): void
    {
        Http::fake(fn () => Http::response('error', 500));

        $this->post(self::PUBLIC.'/checks', ['url' => 'down.vn']);
        $check = $this->runAll(SeoCheck::firstOrFail());

        $this->assertTrue($check->isDone());
        $this->assertSame('fail', $this->find($check, 'home_status')['status']);
        $this->assertSame('fail', $this->find($check, 'robots_file')['status']);
        $this->assertSame('info', $this->find($check, 'bot_access')['status']);
    }

    public function test_internal_and_invalid_urls_are_rejected(): void
    {
        foreach (['http://127.0.0.1', 'intranet.example', 'ftp://shopabc.vn', 'localhost'] as $url) {
            $this->from(self::PUBLIC.'/')->post(self::PUBLIC.'/checks', ['url' => $url])->assertRedirect(self::PUBLIC.'/')->assertSessionHasErrors('url');
        }
        $this->assertSame(0, SeoCheck::count());
    }

    public function test_recent_result_is_reused(): void
    {
        $this->fakeSite("User-agent: *\nAllow: /\n");
        $this->post(self::PUBLIC.'/checks', ['url' => 'shopabc.vn']);
        $first = $this->runAll(SeoCheck::firstOrFail());

        $this->post(self::PUBLIC.'/checks', ['url' => 'https://shopabc.vn'])->assertRedirect(route('seocheck.public.show', $first));
        $this->assertSame(1, SeoCheck::count());

        $this->travel(25)->hours();
        $this->post(self::PUBLIC.'/checks', ['url' => 'shopabc.vn']);
        $this->assertSame(2, SeoCheck::count());
    }

    public function test_rate_limit_per_ip(): void
    {
        config(['seocheck.limits.per_hour' => 3]);
        Http::fake();

        for ($i = 1; $i <= 3; $i++) {
            $this->post(self::PUBLIC.'/checks', ['url' => "site{$i}.vn"])->assertSessionHasNoErrors();
        }
        $this->from(self::PUBLIC.'/')->post(self::PUBLIC.'/checks', ['url' => 'site4.vn'])->assertSessionHasErrors('url');
        $this->assertSame(3, SeoCheck::count());
    }

    public function test_unknown_step_is_404_and_done_step_is_not_rerun(): void
    {
        $this->fakeSite("User-agent: *\nAllow: /\n");
        $this->post(self::PUBLIC.'/checks', ['url' => 'shopabc.vn']);
        $check = SeoCheck::firstOrFail();

        $this->postJson(self::PUBLIC."/checks/{$check->uuid}/steps/hack")->assertNotFound();
        $this->postJson(self::PUBLIC."/checks/{$check->uuid}/steps/robots")->assertOk();
        $count = count(Http::recorded());
        $this->postJson(self::PUBLIC."/checks/{$check->uuid}/steps/robots")->assertOk();
        $this->assertSame($count, count(Http::recorded()));
    }
}
