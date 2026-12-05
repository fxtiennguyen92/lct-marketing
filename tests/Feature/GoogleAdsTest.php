<?php

namespace Tests\Feature;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Integrations\ConnectionTester;
use App\Integrations\Google\GoogleAdsApi;
use App\Integrations\Sync\SyncService;
use App\Models\Company;
use App\Models\DataSource;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleAdsTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = ['oauth2.googleapis.com/token' => ['access_token' => 'sa-token', 'expires_in' => 3600]];

    private function source(?string $login = '9998887776'): DataSource
    {
        $this->configureServiceAccount();

        return DataSource::create([
            'company_id' => Company::factory()->create()->id,
            'provider' => Provider::GoogleAds,
            'external_id' => '1234567890',
            'status' => SourceStatus::Connected,
            'meta' => ['login_customer_id' => $login, 'currency' => 'VND'],
        ]);
    }

    /** Trả kết quả GAQL theo bảng FROM của câu truy vấn. */
    private function fakeAds(array $byResource, array &$requests = []): void
    {
        Http::fake(function (Request $req) use ($byResource, &$requests) {
            if (str_contains($req->url(), 'oauth2.googleapis.com')) {
                return Http::response(['access_token' => 'sa-token', 'expires_in' => 3600]);
            }
            $requests[] = $req;
            $q = (string) ($req['query'] ?? '');
            preg_match('/FROM (\w+)/', $q, $m);
            $key = str_contains($q, 'segments.device') ? 'device' : ($m[1] ?? '');

            return Http::response(['results' => $byResource[$key] ?? []]);
        });
    }

    public function test_sync_writes_totals_campaigns_types_devices_and_search_terms(): void
    {
        $source = $this->source();
        $d = CarbonImmutable::today()->subDays(2)->format('Y-m-d');
        $metrics = fn ($cost, $clicks, $conv, $value = 0) => ['costMicros' => (string) ($cost * 1_000_000), 'impressions' => (string) ($clicks * 20), 'clicks' => (string) $clicks, 'conversions' => $conv, 'conversionsValue' => $value];
        $requests = [];
        $this->fakeAds([
            'customer' => [['segments' => ['date' => $d], 'metrics' => $metrics(500000, 100, 4, 2_000_000)]],
            'device' => [['segments' => ['date' => $d, 'device' => 'MOBILE'], 'metrics' => $metrics(300000, 70, 2)]],
            'campaign' => [
                ['segments' => ['date' => $d], 'campaign' => ['id' => '1', 'name' => 'Search A', 'advertisingChannelType' => 'SEARCH'], 'metrics' => $metrics(200000, 60, 3)],
                ['segments' => ['date' => $d], 'campaign' => ['id' => '2', 'name' => 'Search B', 'advertisingChannelType' => 'SEARCH'], 'metrics' => $metrics(100000, 20, 0)],
                ['segments' => ['date' => $d], 'campaign' => ['id' => '3', 'name' => 'PMax', 'advertisingChannelType' => 'PERFORMANCE_MAX'], 'metrics' => $metrics(200000, 20, 1)],
            ],
            'search_term_view' => [
                ['segments' => ['date' => $d], 'searchTermView' => ['searchTerm' => 'đồng hồ'], 'metrics' => $metrics(50000, 10, 1)],
                // cùng từ khoá ở nhóm quảng cáo khác → cộng dồn, không ghi đè
                ['segments' => ['date' => $d], 'searchTermView' => ['searchTerm' => 'đồng hồ'], 'metrics' => $metrics(30000, 5, 0)],
            ],
        ], $requests);

        $run = app(SyncService::class)->run($source, CarbonImmutable::parse($d), CarbonImmutable::parse($d));
        $this->assertSame('success', $run->status, (string) $run->error);

        $v = fn ($metric, $dim = '', $dv = null) => (float) DB::table('metrics_daily')->where('data_source_id', $source->id)
            ->where('metric', $metric)->where('dimension', $dim)->when($dv, fn ($q) => $q->where('dimension_value', $dv))->sum('value');
        $this->assertSame(500000.0, $v('cost'));
        $this->assertSame(4.0, $v('conversions'));
        $this->assertSame(2000000.0, $v('conversions_value'));
        $this->assertSame(300000.0, $v('cost', 'channel_type', 'SEARCH'));
        $this->assertSame(200000.0, $v('cost', 'channel_type', 'PERFORMANCE_MAX'));
        $this->assertSame(60.0, $v('clicks', 'campaign', 'Search A'));
        $this->assertSame(15.0, $v('clicks', 'search_term', 'đồng hồ'));
        $this->assertSame(300000.0, $v('cost', 'device', 'MOBILE'));

        // Tài khoản con qua MCC: luôn gửi login-customer-id, không cần developer token
        foreach ($requests as $req) {
            $this->assertSame('9998887776', $req->header('login-customer-id')[0] ?? null);
            $this->assertStringContainsString('/v26/customers/1234567890/googleAds:search', $req->url());
        }
    }

    public function test_accounts_lists_direct_accounts_and_mcc_children(): void
    {
        $this->configureServiceAccount();
        Http::fake(function (Request $req) {
            $url = $req->url();
            if (str_contains($url, 'oauth2')) {
                return Http::response(['access_token' => 't', 'expires_in' => 3600]);
            }
            if (str_contains($url, 'listAccessibleCustomers')) {
                return Http::response(['resourceNames' => ['customers/1111111111', 'customers/2222222222', 'customers/3333333333']]);
            }
            $q = (string) $req['query'];
            if (str_contains($url, '1111111111')) { // tài khoản thường
                return Http::response(['results' => [['customer' => ['id' => '1111111111', 'descriptiveName' => 'Khách A', 'manager' => false, 'currencyCode' => 'VND', 'status' => 'ENABLED']]]]);
            }
            if (str_contains($url, '3333333333')) { // tài khoản đã huỷ
                return Http::response(['error' => ['code' => 403, 'message' => 'The customer account is not enabled', 'details' => [['errors' => [['errorCode' => ['authorizationError' => 'CUSTOMER_NOT_ENABLED']]]]]]], 403);
            }
            if (str_contains($q, 'FROM customer_client')) {
                $this->assertSame('2222222222', $req->header('login-customer-id')[0]);

                return Http::response(['results' => [
                    ['customerClient' => ['id' => '4444444444', 'descriptiveName' => 'Khách B', 'currencyCode' => 'USD']],
                    ['customerClient' => ['id' => '1111111111', 'descriptiveName' => 'Khách A', 'currencyCode' => 'VND']],
                ]]);
            }

            return Http::response(['results' => [['customer' => ['id' => '2222222222', 'descriptiveName' => 'MCC LiMar', 'manager' => true, 'status' => 'ENABLED']]]]);
        });

        $accounts = collect(app(GoogleAdsApi::class)->accounts())->keyBy('id');
        $this->assertSame(['1111111111', '4444444444'], $accounts->pluck('id')->sort()->values()->all(), 'bỏ MCC và tài khoản đã huỷ, không trùng');
        $this->assertNull($accounts['1111111111']['login'], 'truy cập trực tiếp thì không cần MCC');
        $this->assertSame('2222222222', $accounts['4444444444']['login']);
        $this->assertSame('USD', $accounts['4444444444']['currency']);
        $this->assertStringContainsString('MCC 222-222-2222', $accounts['4444444444']['name']);
    }

    public function test_friendly_errors(): void
    {
        $source = $this->source(null);
        $cases = [
            ['SERVICE_DISABLED', 'Google Ads API has not been used in project 123', 'chưa được bật'],
            ['CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION', 'not approved', 'quyền Explorer'],
            ['USER_PERMISSION_DENIED', 'User doesn\'t have permission', 'Chỉ đọc'],
        ];
        foreach ($cases as [$code, $message, $expect]) {
            Http::fake(fn (Request $req) => str_contains($req->url(), 'oauth2')
                ? Http::response(['access_token' => 't', 'expires_in' => 3600])
                : Http::response(['error' => ['code' => 403, 'message' => $message, 'details' => [['errors' => [['errorCode' => ['authorizationError' => $code]]]]]]], 403));
            $result = app(ConnectionTester::class)->test($source);
            $this->assertFalse($result['ok']);
            $this->assertStringContainsString($expect, $result['message'], $code);
            // Fake mới được nối thêm phía sau: xoá để lần lặp sau dùng đúng fake
            Http::swap(new Factory);
        }
    }

    public function test_choosing_account_saves_mcc_and_adds_dashboard_widgets(): void
    {
        $this->configureServiceAccount();
        $company = Company::factory()->create();
        $admin = User::factory()->admin()->create(['current_company_id' => $company->id]);
        Http::fake(function (Request $req) {
            $url = $req->url();
            if (str_contains($url, 'oauth2')) {
                return Http::response(['access_token' => 't', 'expires_in' => 3600]);
            }
            if (str_contains($url, 'listAccessibleCustomers')) {
                return Http::response(['resourceNames' => ['customers/2222222222']]);
            }
            $q = (string) ($req['query'] ?? '');
            if (str_contains($q, 'FROM customer_client')) {
                return Http::response(['results' => [['customerClient' => ['id' => '4444444444', 'descriptiveName' => 'Khách B', 'currencyCode' => 'VND']]]]);
            }
            if (str_contains($q, 'customer.manager')) {
                return Http::response(['results' => [['customer' => ['id' => '2222222222', 'descriptiveName' => 'MCC', 'manager' => true, 'status' => 'ENABLED']]]]);
            }

            if (str_contains($q, 'LAST_7_DAYS')) { // kiểm tra kết nối
                return Http::response(['results' => [['customer' => ['currencyCode' => 'VND'], 'metrics' => ['costMicros' => '1500000000', 'clicks' => '42']]]]);
            }

            return Http::response(['results' => []]); // đồng bộ lần đầu chạy ngay trong test
        });

        $this->actingAs($admin)->get(route('sources.index'))->assertOk()
            ->assertSee('Google Ads')->assertSee('Khách B — MCC 222-222-2222')->assertSee('Cách kết nối Google Ads');
        $dashboard = $company->getOrCreateDashboard();
        $before = $dashboard->widgets()->count();

        $this->put(route('sources.update', 'google_ads'), ['external_id' => '4444444444'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã thêm 5 biểu đồ Google Ads'));
        $source = $company->fresh()->source(Provider::GoogleAds);
        $this->assertSame(SourceStatus::Connected, $source->status);
        $this->assertEquals(['login_customer_id' => '2222222222', 'currency' => 'VND'], $source->meta);
        $this->assertSame($before + 5, $dashboard->widgets()->count());

        // Chọn lại không thêm trùng
        $this->put(route('sources.update', 'google_ads'), ['external_id' => '4444444444']);
        $this->assertSame($before + 5, $dashboard->widgets()->count());
    }

    public function test_via_ga4_when_ads_api_is_not_approved(): void
    {
        $this->configureServiceAccount();
        $company = Company::factory()->create();
        $admin = User::factory()->admin()->create(['current_company_id' => $company->id]);
        DataSource::create(['company_id' => $company->id, 'provider' => Provider::Ga4, 'external_id' => '555', 'name' => 'Website A', 'status' => SourceStatus::Connected]);
        $d = CarbonImmutable::today()->subDays(2)->format('Ymd');
        $linked = true;
        Http::fake(function (Request $req) use ($d, &$linked) {
            $url = $req->url();
            if (str_contains($url, 'oauth2')) {
                return Http::response(['access_token' => 't', 'expires_in' => 3600]);
            }
            if (str_contains($url, 'googleads.googleapis.com')) { // project mới có quyền Test
                return Http::response(['error' => ['code' => 403, 'message' => 'not approved', 'details' => [['errors' => [['errorCode' => ['authorizationError' => 'CLOUD_PROJECT_NOT_APPROVED_FOR_PRODUCTION']]]]]]], 403);
            }
            if (str_contains($url, 'analyticsadmin')) {
                return Http::response(['accountSummaries' => [['displayName' => 'Khách A', 'propertySummaries' => [['property' => 'properties/555', 'displayName' => 'Website A']]]]]);
            }
            if (str_contains($url, 'webmasters')) {
                return Http::response(['siteEntry' => []]);
            }
            $this->assertStringContainsString('properties/555:runReport', $url);
            $dim = $req['dimensions'][1]['name'];
            $this->assertSame(['advertiserAdCost', 'advertiserAdImpressions', 'advertiserAdClicks', 'keyEvents', 'totalRevenue'], array_column($req['metrics'], 'name'));
            $row = fn ($v, $cost, $clicks, $conv) => ['dimensionValues' => [['value' => $d], ['value' => $v]], 'metricValues' => [['value' => (string) $cost], ['value' => '900'], ['value' => (string) $clicks], ['value' => (string) $conv], ['value' => '0']]];
            $rows = ! $linked ? [] : match ($dim) {
                'sessionGoogleAdsCampaignName' => [$row('Search A', 300000, 40, 3), $row('PMax', 200000, 20, 1), $row('(not set)', 0, 0, 50)],
                'sessionGoogleAdsCampaignType' => [$row('Search', 300000, 40, 3), $row('Performance Max', 200000, 20, 1)],
                'deviceCategory' => [$row('mobile', 350000, 45, 2)],
                'sessionGoogleAdsQuery' => [$row('đồng hồ', 0, 12, 1)],
            };

            return Http::response(['rows' => $rows, 'metadata' => ['currencyCode' => 'VND']]);
        });

        // Ads API bị chặn nhưng vẫn có lựa chọn qua GA4, kèm giải thích
        $this->actingAs($admin)->get(route('sources.index'))->assertOk()
            ->assertSee('Qua GA4: Website A')->assertSee('Vẫn dùng được cách');

        // GA4 chưa liên kết Google Ads: kiểm tra báo rõ
        $linked = false;
        $this->put(route('sources.update', 'google_ads'), ['external_id' => 'ga4:555'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'chưa có số liệu Google Ads'));

        // Đã liên kết: kiểm tra thành công, đồng bộ đổ vào đúng các chiều của widget Google Ads
        $linked = true;
        $this->put(route('sources.update', 'google_ads'), ['external_id' => 'ga4:555'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã chọn'));
        $source = $company->fresh()->source(Provider::GoogleAds);
        $this->assertSame(SourceStatus::Connected, $source->status);
        $this->assertStringContainsString('2 chiến dịch', app(ConnectionTester::class)->test($source)['message']);

        $run = app(SyncService::class)->run($source->fresh(), CarbonImmutable::parse($d), CarbonImmutable::parse($d));
        $this->assertSame('success', $run->status, (string) $run->error);
        $v = fn ($metric, $dim = '', $dv = null) => (float) DB::table('metrics_daily')->where('data_source_id', $source->id)
            ->where('metric', $metric)->where('dimension', $dim)->when($dv, fn ($q) => $q->where('dimension_value', $dv))->sum('value');
        $this->assertSame(500000.0, $v('cost'), 'tổng = cộng các chiến dịch, bỏ (not set)');
        $this->assertSame(4.0, $v('conversions'));
        $this->assertSame(300000.0, $v('cost', 'channel_type', 'Search'));
        $this->assertSame(45.0, $v('clicks', 'device', 'mobile'));
        $this->assertSame(12.0, $v('clicks', 'search_term', 'đồng hồ'));
        $this->assertSame('VND', $source->fresh()->meta['currency']);

        // Widget hiện nhãn tiếng Việt
        $this->actingAs($admin);
        // Widget đã được tự thêm khi kết nối
        $id = $company->getOrCreateDashboard()->widgets()->where('type', 'ads_campaign_types')->value('id');
        $this->assertContains('Tìm kiếm', $this->getJson(route('widgets.data', $id).'?range=7d')->json('data.categories'));
    }
}
