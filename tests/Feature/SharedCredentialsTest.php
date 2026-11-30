<?php

namespace Tests\Feature;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Integrations\Google\ServiceAccount;
use App\Integrations\Meta\MetaCredentials;
use App\Integrations\Sync\SyncService;
use App\Models\Company;
use App\Models\Connection;
use App\Models\DataSource;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Kết nối dùng chung: Service Account Google + System User token Meta.
 * Admin cấu hình một lần, mỗi công ty chỉ chọn property/site/Page, không đăng nhập.
 */
class SharedCredentialsTest extends TestCase
{
    use RefreshDatabase;

    private const ALL_SCOPES = ['pages_show_list', 'pages_read_engagement', 'read_insights', 'instagram_basic', 'instagram_manage_insights'];

    public function test_admin_uploads_service_account_and_manager_cannot(): void
    {
        $admin = User::factory()->admin()->create();
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->get(route('admin.settings'))->assertForbidden();

        $this->actingAs($admin)->post(route('admin.settings.google'), ['json' => '{"type":"user"}'])->assertSessionHasErrors('google');
        $this->actingAs($admin)->post(route('admin.settings.google'), ['json' => $this->serviceAccountJson()])->assertSessionHasNoErrors();

        $this->assertSame('lct-dashboard@lct-test.iam.gserviceaccount.com', app(ServiceAccount::class)->email());
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('lct-dashboard@lct-test.iam.gserviceaccount.com');
        // Giá trị trong DB được mã hoá
        $this->assertStringNotContainsString('PRIVATE KEY', (string) DB::table('settings')->value('value'));
    }

    public function test_company_picks_property_and_syncs_without_login(): void
    {
        Setting::put(ServiceAccount::SETTING, $this->serviceAccountJson());
        $admin = User::factory()->admin()->create();
        $company = Company::factory()->create();
        $day = CarbonImmutable::yesterday()->format('Ymd');

        Http::fake([
            'oauth2.googleapis.com/token' => function (Request $r) {
                // JWT ký bằng khoá của service account
                $this->assertSame('urn:ietf:params:oauth:grant-type:jwt-bearer', $r['grant_type']);
                $this->assertCount(3, explode('.', $r['assertion']));

                return Http::response(['access_token' => 'sa-token', 'expires_in' => 3600]);
            },
            'analyticsadmin.googleapis.com/*' => Http::response(['accountSummaries' => [[
                'displayName' => 'Khách A',
                'propertySummaries' => [['property' => 'properties/555', 'displayName' => 'Website A']],
            ]]]),
            'www.googleapis.com/webmasters/v3/sites' => Http::response(['siteEntry' => []]),
            'analyticsdata.googleapis.com/*' => fn (Request $r) => Http::response(['rows' => [[
                'dimensionValues' => array_merge([['value' => $day]], count($r['dimensions'] ?? []) > 1 ? [['value' => 'Direct']] : []),
                'metricValues' => array_fill(0, count($r['metrics']), ['value' => '7']),
            ]]]),
        ]);

        $this->actingAs($admin)->get(route('sources.index'))->assertOk()->assertSee('Website A — Khách A');
        $this->actingAs($admin)->put(route('sources.update', 'ga4'), ['external_id' => '555'])->assertSessionHasNoErrors();

        $source = $company->dataSources()->where('provider', 'ga4')->first();
        $this->assertNull($source->connection_id);
        $this->assertSame(SourceStatus::Connected, $source->status);

        // QUEUE_CONNECTION=sync trong test → job đồng bộ đã chạy
        $this->assertDatabaseHas('metrics_daily', ['data_source_id' => $source->id, 'metric' => 'sessions', 'value' => 7]);
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'analyticsdata') && $r->hasHeader('Authorization', 'Bearer sa-token'));
    }

    public function test_missing_permission_explains_which_email_to_add(): void
    {
        Setting::put(ServiceAccount::SETTING, $this->serviceAccountJson());
        $company = Company::factory()->create();
        $source = DataSource::create(['company_id' => $company->id, 'provider' => Provider::Ga4, 'external_id' => '999', 'status' => SourceStatus::Connected]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 't', 'expires_in' => 3600]),
            '*' => Http::response(['error' => ['message' => 'User does not have sufficient permissions']], 403),
        ]);

        $run = app(SyncService::class)->run($source);

        $this->assertSame('failed', $run->status);
        $this->assertStringContainsString('lct-dashboard@lct-test.iam.gserviceaccount.com', $run->error);
    }

    public function test_meta_system_token_lists_pages_and_links_instagram(): void
    {
        $admin = User::factory()->admin()->create();
        $company = Company::factory()->create();
        Http::fake([
            'graph.facebook.com/*/me?*' => Http::response(['id' => '1', 'name' => 'LCT System User']),
            'graph.facebook.com/*/me/accounts*' => Http::response(['data' => [
                ['id' => '100', 'name' => 'Page A', 'access_token' => 'page-a', 'instagram_business_account' => ['id' => '200', 'username' => 'page.a']],
                ['id' => '101', 'name' => 'Page B', 'access_token' => 'page-b'],
            ]]),
            'graph.facebook.com/*' => Http::response(['id' => 'x', 'name' => 'ok', 'username' => 'page.a', 'followers_count' => 10, 'data' => []]),
        ]);

        $this->actingAs($admin)->post(route('admin.settings.meta'), ['token' => str_repeat('E', 40)])->assertSessionHasNoErrors();
        $this->assertNotNull(app(MetaCredentials::class)->systemToken());

        $this->actingAs($admin)->get(route('sources.index'))->assertOk()->assertSee('Page A')->assertSee('Page B');
        $this->actingAs($admin)->put(route('sources.update', 'facebook'), ['external_id' => '100'])->assertSessionHasNoErrors();

        $fb = $company->dataSources()->where('provider', 'facebook')->first();
        $ig = $company->dataSources()->where('provider', 'instagram')->first();
        $this->assertSame('page-a', $fb->page_token);
        $this->assertSame('200', $ig->external_id);
        $this->assertSame('@page.a', $ig->name);

        // Page không có Instagram → nguồn Instagram "không khả dụng"
        $this->actingAs($admin)->put(route('sources.update', 'facebook'), ['external_id' => '101'])->assertSessionHasNoErrors();
        $this->assertSame(SourceStatus::Unavailable, $ig->fresh()->status);
    }

    public function test_company_specific_meta_token_overrides_system_token(): void
    {
        $admin = User::factory()->admin()->create();
        $company = Company::factory()->create();
        Setting::put(MetaCredentials::SETTING, 'system-token');
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '9', 'name' => 'Khách riêng'])]);

        $this->actingAs($admin)->post(route('connections.token'), ['token' => str_repeat('T', 40)])->assertSessionHasNoErrors();

        $this->assertSame(str_repeat('T', 40), app(MetaCredentials::class)->tokenFor($company->fresh()));
    }

    /** Giả lập Graph API: /me, /debug_token theo từng token, đổi token dài hạn. */
    private function fakeMeta(array $tokens): void
    {
        Http::fake([
            'graph.facebook.com/*/debug_token*' => fn ($request) => Http::response(['data' => $tokens[$request['input_token']] ?? []]),
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'LONG-'.str_repeat('L', 30), 'token_type' => 'bearer']),
            'graph.facebook.com/*/me*' => Http::response(['id' => '77', 'name' => 'Tiến Nguyễn']),
        ]);
    }

    public function test_short_lived_personal_token_is_rejected_without_app_secret(): void
    {
        $admin = User::factory()->admin()->create();
        Company::factory()->create();
        $short = 'SHORT-'.str_repeat('S', 30);
        $this->fakeMeta([$short => ['type' => 'USER', 'expires_at' => now()->addHour()->timestamp, 'scopes' => self::ALL_SCOPES]]);

        $this->actingAs($admin)->post(route('connections.token'), ['token' => $short])->assertSessionHasErrors('connection');
        $this->assertSame(0, Connection::count());
    }

    public function test_short_lived_personal_token_is_exchanged_when_app_is_configured(): void
    {
        $admin = User::factory()->admin()->create();
        $company = Company::factory()->create();
        Setting::put(MetaCredentials::APP_ID, '1234567890');
        Setting::put(MetaCredentials::APP_SECRET, str_repeat('a', 32));
        $short = 'SHORT-'.str_repeat('S', 30);
        $long = 'LONG-'.str_repeat('L', 30);
        $this->fakeMeta([
            $short => ['type' => 'USER', 'expires_at' => now()->addHour()->timestamp, 'scopes' => self::ALL_SCOPES],
            $long => ['type' => 'USER', 'expires_at' => now()->addDays(60)->timestamp, 'scopes' => self::ALL_SCOPES],
        ]);

        $this->actingAs($admin)->post(route('connections.token'), ['token' => $short])->assertSessionHasNoErrors();

        $conn = $company->fresh()->connection('facebook');
        $this->assertSame($long, $conn->access_token);
        $this->assertTrue($conn->expires_at->greaterThan(now()->addDays(50)));
        $this->assertSame('USER', $conn->scopes['type']);
    }

    public function test_token_missing_required_scopes_is_rejected(): void
    {
        $admin = User::factory()->admin()->create();
        Company::factory()->create();
        $token = 'SYS-'.str_repeat('X', 30);
        $this->fakeMeta([$token => ['type' => 'SYSTEM_USER', 'expires_at' => 0, 'scopes' => ['pages_show_list']]]);

        $this->actingAs($admin)->post(route('connections.token'), ['token' => $token])
            ->assertSessionHasErrors('connection');
    }

    public function test_admin_saves_meta_app_credentials(): void
    {
        $admin = User::factory()->admin()->create();
        Http::fake(['graph.facebook.com/*' => Http::response(['id' => '1234567890', 'name' => 'LicorMarketing'])]);

        $this->actingAs($admin)->post(route('admin.settings.meta-app'), ['app_id' => '1234567890', 'app_secret' => str_repeat('b', 32)])
            ->assertSessionHasNoErrors();

        $this->assertTrue(app(MetaCredentials::class)->hasApp());
        $this->actingAs($admin)->get(route('admin.settings'))->assertOk()->assertSee('App ID / App Secret');
    }
}
