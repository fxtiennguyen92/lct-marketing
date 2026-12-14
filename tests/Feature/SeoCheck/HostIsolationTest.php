<?php

namespace Tests\Feature\SeoCheck;

use App\Models\User;
use App\Modules\SeoCheck\Support\Criteria;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HostIsolationTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC = 'http://check-seo.licortech.com';

    public function test_public_domain_serves_the_tool_home(): void
    {
        $this->get(self::PUBLIC.'/')->assertOk()->assertSee('ChatGPT có đọc được website của bạn không?')
            ->assertSee('<link rel="canonical" href="https://check-seo.licortech.com/">', false)
            ->assertSee('<meta property="og:image" content="https://check-seo.licortech.com/og-check-seo.png">', false)
            ->assertSee('<meta property="og:url" content="https://check-seo.licortech.com/">', false)
            ->assertSee('<meta property="og:title" content="Kiểm tra SEO cho Google và AI search">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false);
        $this->assertFileExists(public_path('og-check-seo.png'));
    }

    public function test_criteria_page_explains_every_scored_check(): void
    {
        $res = $this->get(self::PUBLIC.'/tieu-chi')->assertOk()
            ->assertSee('Công cụ kiểm tra những gì, và vì sao')
            ->assertSee('<link rel="canonical" href="https://check-seo.licortech.com/tieu-chi">', false);
        foreach (array_keys(config('seocheck.weights')) as $id) {
            $this->assertTrue(collect(Criteria::groups())->flatMap(fn ($g) => array_column($g['items'], 'id'))->contains($id) || in_array($id, ['page_status', 'home_status'], true), "Thiếu mô tả tiêu chí {$id}");
        }
        $res->assertSee('Theo tài liệu chính thức')->assertSee('Quy ước của ngành')->assertSee('https://developers.google.com/search/docs/crawling-indexing/robots/robots_txt', false);

        // Ngưỡng hiển thị đọc từ cùng file cấu hình với code kiểm tra
        $res->assertSee('Rất quan trọng · trọng số 5')->assertSee('Điểm sẵn sàng kỹ thuật');
        config(['seocheck.thresholds.max_snippet_min' => 77]);
        $this->get(self::PUBLIC.'/tieu-chi')->assertSee('max-snippet dưới 77 ký tự');
        $this->get(self::PUBLIC.'/sitemap.xml')->assertSee('https://check-seo.licortech.com/tieu-chi');
        $this->get('http://localhost/tieu-chi')->assertNotFound();
    }

    public function test_marketing_routes_are_404_on_public_domain(): void
    {
        foreach (['/login', '/forgot-password', '/guide', '/sources', '/companies/select', '/admin/companies', '/admin/settings', '/admin/radar', '/radar-api/config', '/cron/abc', '/progress', '/check-seo', '/profile'] as $path) {
            $this->get(self::PUBLIC.$path)->assertNotFound();
        }
        $this->post(self::PUBLIC.'/login', ['email' => 'a@b.c', 'password' => 'x'])->assertNotFound();
        $this->post(self::PUBLIC.'/radar-api/runs')->assertNotFound();
    }

    public function test_marketing_routes_are_404_on_public_domain_even_when_logged_in(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->get(self::PUBLIC.'/admin/companies')->assertNotFound();
        $this->get(self::PUBLIC.'/check-seo')->assertNotFound();
    }

    public function test_health_check_and_robots_work_on_public_domain(): void
    {
        $this->get(self::PUBLIC.'/up')->assertOk();
        $this->get(self::PUBLIC.'/robots.txt')->assertOk()
            ->assertSee('Disallow: /r/')
            ->assertSee('Sitemap: https://check-seo.licortech.com/sitemap.xml');
        $this->get(self::PUBLIC.'/sitemap.xml')->assertOk()->assertSee('<loc>https://check-seo.licortech.com/</loc>', false);
    }

    public function test_marketing_domain_keeps_its_own_routes_and_robots(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get('/login')->assertOk();
        $robots = $this->get('/robots.txt')->assertOk();
        $this->assertSame("User-agent: *\nDisallow:\n", $robots->getContent());
    }

    public function test_tool_routes_do_not_exist_on_marketing_domain(): void
    {
        $this->get('/r/abc')->assertNotFound();
        $this->get('/sitemap.xml')->assertNotFound();
    }

    public function test_legacy_path_redirects_permanently_to_public_domain(): void
    {
        $this->get('/check-seo')->assertStatus(301)->assertRedirect('https://check-seo.licortech.com/');
        $this->get('/check-seo/r/abc?x=1')->assertStatus(301)->assertRedirect('https://check-seo.licortech.com/r/abc?x=1');
    }

    public function test_legacy_path_keeps_http_and_port_on_local_machine(): void
    {
        $this->app['env'] = 'local';
        config(['seocheck.public_domain' => 'check-seo.localhost']);

        $this->get('http://127.0.0.1:8000/check-seo')->assertStatus(302)->assertRedirect('http://check-seo.localhost:8000/');
    }
}
