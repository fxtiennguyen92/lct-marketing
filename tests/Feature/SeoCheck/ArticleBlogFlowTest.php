<?php

namespace Tests\Feature\SeoCheck;

use App\Modules\SeoCheck\Models\SeoCheck;
use App\Modules\SeoCheck\Support\ArticleAudit;
use App\Modules\SeoCheck\Support\HostResolver;
use App\Modules\SeoCheck\Support\HtmlDoc;
use App\Modules\SeoCheck\Support\PageTypeDetector;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArticleBlogFlowTest extends TestCase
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

    public static function goodArticle(string $title = 'Máy lọc nước RO hay Nano: chọn loại nào cho nước máy Hà Nội?'): string
    {
        $para = str_repeat('Máy RO lọc được gần như mọi tạp chất nhưng xả nước thải, còn Nano giữ khoáng và hợp với nước máy có TDS thấp. ', 30);
        $date = now()->subMonths(2)->toAtomString();

        return <<<HTML
<!doctype html><html><head><title>{$title}</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="description" content="So sánh máy lọc nước RO và Nano cho nước máy Hà Nội: khả năng lọc, chi phí lõi, nước thải và nên chọn loại nào theo chỉ số TDS.">
<meta property="og:type" content="article">
<link rel="canonical" href="https://shopabc.vn/blog/ro-hay-nano">
<script type="application/ld+json">{"@type":"BlogPosting","headline":"{$title}","author":{"@type":"Person","name":"Nguyễn Văn A","url":"https://shopabc.vn/tac-gia/nguyen-van-a"},"datePublished":"{$date}"}</script>
</head><body><header><nav><a href="/">Trang chủ</a></nav></header>
<article><h1>{$title}</h1><p class="byline">Tác giả <a href="/tac-gia/nguyen-van-a">Nguyễn Văn A</a></p>
<h2>Máy RO là gì?</h2><p>{$para}</p>
<h2>Nên chọn RO hay Nano cho nước máy?</h2><p>{$para}</p>
<ul><li>RO: lọc sạch nhất</li><li>Nano: giữ khoáng</li></ul>
<img src="/a.jpg" alt="Lõi lọc RO sau 6 tháng">
<p>Xem thêm <a href="/blog/thay-loi-ro">cách thay lõi RO</a> và <a href="/san-pham/may-ro">máy RO bán chạy</a>.</p>
</article><footer>© Shop</footer></body></html>
HTML;
    }

    private function thinArticle(): string
    {
        return '<!doctype html><html><head><title>Tin</title><meta property="og:type" content="article"></head><body><article><h1>Tin</h1><p>Ngắn thôi.</p><img src="/x.jpg"></article></body></html>';
    }

    private function listing(): string
    {
        $items = '';
        foreach (['ro-hay-nano', 'thay-loi-ro', 'nuoc-gieng'] as $slug) {
            $items .= "<article><h2><a href=\"/blog/{$slug}\">Bài {$slug}</a></h2><p>Tóm tắt</p></article>";
        }

        return "<!doctype html><html><head><title>Blog Shop ABC</title></head><body><main>{$items}<a href=\"/blog/page/2\">Trang sau</a><a href=\"/category/meo\">Mẹo</a></main></body></html>";
    }

    private function fake(): void
    {
        Http::fake(function (Request $request) {
            return match ($request->url()) {
                'https://shopabc.vn/blog/ro-hay-nano' => Http::response(self::goodArticle(), 200, ['Content-Type' => 'text/html']),
                'https://shopabc.vn/blog/thay-loi-ro', 'https://shopabc.vn/blog/nuoc-gieng' => Http::response($this->thinArticle(), 200, ['Content-Type' => 'text/html']),
                'https://shopabc.vn/blog' => Http::response($this->listing(), 200, ['Content-Type' => 'text/html']),
                'https://shopabc.vn/robots.txt' => Http::response("User-agent: *\nDisallow: /blog/an\n", 200, ['Content-Type' => 'text/plain']),
                default => Http::response('', 404),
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

    public function test_detector(): void
    {
        $this->assertSame('site', PageTypeDetector::detect('https://a.vn/', null));
        $this->assertSame('article', PageTypeDetector::detect('https://a.vn/blog/x', new HtmlDoc(self::goodArticle(), 'https://a.vn/blog/x')));
        $this->assertSame('blog', PageTypeDetector::detect('https://a.vn/blog', new HtmlDoc($this->listing(), 'https://a.vn/blog')));
    }

    public function test_question_headings(): void
    {
        foreach (['Máy RO là gì?', 'Tại sao nước có mùi clo', 'Nên chọn RO hay Nano', 'Bao lâu thay lõi một lần', 'How to choose'] as $h) {
            $this->assertTrue(ArticleAudit::isQuestion($h), $h);
        }
        foreach (['Giới thiệu', 'Kết luận', 'AI search và SEO'] as $h) {
            $this->assertFalse(ArticleAudit::isQuestion($h), $h);
        }
    }

    public function test_good_article_is_auto_detected_and_passes(): void
    {
        $this->fake();
        $this->post(self::PUBLIC.'/checks', ['url' => 'https://shopabc.vn/blog/ro-hay-nano']);
        $check = SeoCheck::firstOrFail();
        $this->assertSame('article', $check->mode);
        $this->assertSame(['page', 'robots'], $check->steps);

        $check = $this->runAll($check);

        foreach (['noindex', 'snippet', 'redirects', 'canonical', 'viewport', 'title', 'meta_description', 'h1', 'structure', 'author', 'freshness', 'images_alt', 'internal_links', 'article_schema', 'schema_consistency', 'robots_search_bots'] as $id) {
            $this->assertSame('pass', $this->find($check, $id)['status'], $id);
        }
        $this->assertSame('Máy lọc nước RO hay Nano: chọn loại nào cho nước máy Hà Nội?', $check->meta()['title']);
    }

    public function test_robots_is_evaluated_for_the_article_path(): void
    {
        Http::fake([
            'https://shopabc.vn/robots.txt' => Http::response("User-agent: OAI-SearchBot\nDisallow: /blog/\n", 200, ['Content-Type' => 'text/plain']),
            'https://shopabc.vn/blog/*' => Http::response(self::goodArticle(), 200, ['Content-Type' => 'text/html']),
        ]);
        $this->post(self::PUBLIC.'/checks', ['url' => 'https://shopabc.vn/blog/ro-hay-nano', 'mode' => 'article']);
        $check = $this->runAll(SeoCheck::firstOrFail());

        $robots = $this->find($check, 'robots_search_bots');
        $this->assertSame('fail', $robots['status']);
        $this->assertStringContainsString('/blog/ro-hay-nano', $robots['detail']);
    }

    public function test_blog_listing_checks_latest_posts_and_aggregates(): void
    {
        $this->fake();
        $this->post(self::PUBLIC.'/checks', ['url' => 'shopabc.vn/blog']);
        $check = SeoCheck::firstOrFail();
        $this->assertSame('blog', $check->mode);

        $check = $this->runAll($check);

        $this->assertSame(['https://shopabc.vn/blog/ro-hay-nano', 'https://shopabc.vn/blog/thay-loi-ro', 'https://shopabc.vn/blog/nuoc-gieng'], $check->meta()['posts']);
        $author = $this->find($check, 'author');
        $this->assertSame('warn', $author['status']);
        $this->assertStringContainsString('1/3 bài đạt', $author['title']);
        $this->assertCount(3, $author['items']);
        $this->assertSame('info', $this->find($check, 'headings')['status']); // Google: không cần chia nhỏ nội dung
        // Độ dài bài chỉ để thông tin (Google: số chữ không phải yếu tố xếp hạng)
        $this->assertSame('info', $this->find($check, 'word_count')['status']);
        $this->assertSame('warn', $this->find($check, 'images_alt')['status']);
        $this->assertCount(3, $check->meta()['pages']);

        $this->get(self::PUBLIC.'/r/'.$check->uuid)->assertOk()->assertSee('Trang blog (nhiều bài)')->assertSee('Không thấy tên tác giả');
    }

    public function test_result_page_offers_rerun_in_other_modes(): void
    {
        $this->fake();
        $this->post(self::PUBLIC.'/checks', ['url' => 'https://shopabc.vn/blog/ro-hay-nano']);
        $check = $this->runAll(SeoCheck::firstOrFail());

        $this->get(self::PUBLIC.'/r/'.$check->uuid)->assertOk()->assertSee('Kiểm tra lại theo:')->assertSee('Cả website')->assertSee('Mở phân tích bằng AI');
        $this->post(self::PUBLIC.'/checks', ['url' => $check->url, 'mode' => 'site']);
        $this->assertSame('site', SeoCheck::latest('id')->first()->mode);
    }
}
