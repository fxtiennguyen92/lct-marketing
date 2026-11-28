<?php

namespace Tests\Feature;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Integrations\ConnectionTester;
use App\Integrations\Sync\MetricWriter;
use App\Integrations\Sync\SyncService;
use App\Models\Company;
use App\Models\Connection;
use App\Models\DataSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncTest extends TestCase
{
    use RefreshDatabase;

    private function googleSource(Provider $provider = Provider::Ga4): DataSource
    {
        $company = Company::factory()->create();
        $conn = Connection::create([
            'company_id' => $company->id, 'provider' => 'google', 'access_token' => 'tok',
            'refresh_token' => 'ref', 'expires_at' => now()->addHour(),
        ]);

        return DataSource::create([
            'company_id' => $company->id, 'connection_id' => $conn->id, 'provider' => $provider,
            'external_id' => $provider === Provider::Ga4 ? '123' : 'sc-domain:example.vn', 'status' => SourceStatus::Connected,
        ]);
    }

    public function test_final_days_are_never_overwritten_and_open_days_are(): void
    {
        $source = $this->googleSource();
        $writer = new MetricWriter(3);
        $old = CarbonImmutable::today()->subDays(10)->format('Y-m-d');
        $recent = CarbonImmutable::today()->subDay()->format('Y-m-d');

        $writer->writeMetrics($source, [
            ['date' => $old, 'metric' => 'sessions', 'value' => 100],
            ['date' => $recent, 'metric' => 'sessions', 'value' => 50],
        ]);
        $this->assertDatabaseHas('metrics_daily', ['date' => $old, 'is_final' => true]);
        $this->assertDatabaseHas('metrics_daily', ['date' => $recent, 'is_final' => false]);

        $writer->writeMetrics($source, [
            ['date' => $old, 'metric' => 'sessions', 'value' => 999],
            ['date' => $recent, 'metric' => 'sessions', 'value' => 80],
        ]);

        $this->assertEquals(100, DB::table('metrics_daily')->where('date', $old)->value('value'));
        $this->assertEquals(80, DB::table('metrics_daily')->where('date', $recent)->value('value'));
        $this->assertSame(2, DB::table('metrics_daily')->count());
    }

    public function test_range_backfills_first_then_only_open_window(): void
    {
        config(['integrations.backfill_days' => 30]);
        $source = $this->googleSource();
        $sync = app(SyncService::class);

        [$from] = $sync->rangeFor($source);
        $this->assertSame(CarbonImmutable::today()->subDays(30)->format('Y-m-d'), $from->format('Y-m-d'));

        (new MetricWriter(3))->writeMetrics($source, [['date' => CarbonImmutable::today()->subDays(5)->format('Y-m-d'), 'metric' => 'sessions', 'value' => 1]]);
        [$from] = $sync->rangeFor($source);
        // ngày chốt cuối là -5 → lấy từ -4 (bù khoảng trống), và không muộn hơn mốc chốt -3
        $this->assertSame(CarbonImmutable::today()->subDays(4)->format('Y-m-d'), $from->format('Y-m-d'));
    }

    public function test_ga4_sync_writes_totals_and_breakdowns(): void
    {
        $source = $this->googleSource();
        $day = CarbonImmutable::yesterday()->format('Ymd');
        Http::fake([
            'analyticsdata.googleapis.com/*' => function ($request) use ($day) {
                $dims = count($request['dimensions']);
                $metrics = count($request['metrics']);
                $row = ['dimensionValues' => [['value' => $day]], 'metricValues' => array_fill(0, $metrics, ['value' => '10'])];
                if ($dims === 2) {
                    $row['dimensionValues'][] = ['value' => 'Organic Search'];
                }

                return Http::response(['rows' => [$row]]);
            },
        ]);

        $run = app(SyncService::class)->run($source);

        $this->assertSame('success', $run->status, (string) $run->error);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'sessions', 'dimension' => '', 'value' => 10]);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'sessions', 'dimension' => 'sessionDefaultChannelGroup', 'dimension_value' => 'Organic Search']);
        $this->assertNotNull($source->fresh()->last_synced_at);
    }

    public function test_revoked_google_token_marks_source_needs_auth(): void
    {
        $source = $this->googleSource();
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid Credentials']], 401)]);

        $run = app(SyncService::class)->run($source);

        $this->assertSame('failed', $run->status);
        $this->assertSame(SourceStatus::NeedsAuth, $source->fresh()->status);
    }

    public function test_expired_token_is_refreshed(): void
    {
        $source = $this->googleSource();
        $source->connection->update(['expires_at' => now()->subMinute()]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'new-token', 'expires_in' => 3600]),
            'analyticsdata.googleapis.com/*' => Http::response(['rows' => [['metricValues' => [['value' => '42']]]]]),
        ]);

        $result = app(ConnectionTester::class)->test($source);

        $this->assertTrue($result['ok'], $result['message']);
        $this->assertSame('new-token', $source->connection->fresh()->access_token);
    }

    public function test_gsc_sync_writes_queries(): void
    {
        $source = $this->googleSource(Provider::Gsc);
        Http::fake([
            'www.googleapis.com/webmasters/*' => function ($request) {
                $dims = $request['dimensions'] ?? [];
                if ($dims === ['date']) {
                    return Http::response(['rows' => [['keys' => [$request['startDate']], 'clicks' => 5, 'impressions' => 100, 'ctr' => 0.05, 'position' => 7.2]]]);
                }
                if ($dims === ['query']) {
                    return Http::response(['rows' => [['keys' => ['đồng hồ'], 'clicks' => 3, 'impressions' => 60, 'ctr' => 0.05, 'position' => 6.1]]]);
                }

                return Http::response(['rows' => [['keys' => ['https://example.vn/'], 'clicks' => 2, 'impressions' => 40, 'ctr' => 0.05, 'position' => 8]]]);
            },
        ]);

        // GSC chốt sau 5 ngày: ngày -7 là đã chốt, ngày -2 vẫn còn được ghi đè
        $run = app(SyncService::class)->run($source, CarbonImmutable::today()->subDays(7), CarbonImmutable::today()->subDays(7));
        app(SyncService::class)->run($source, CarbonImmutable::today()->subDays(2), CarbonImmutable::today()->subDays(2));

        $this->assertSame('success', $run->status, (string) $run->error);
        $this->assertSame(2, DB::table('gsc_queries_daily')->count());
        $this->assertDatabaseHas('gsc_queries_daily', ['date' => CarbonImmutable::today()->subDays(7)->format('Y-m-d'), 'is_final' => true]);
        $this->assertDatabaseHas('gsc_queries_daily', ['date' => CarbonImmutable::today()->subDays(2)->format('Y-m-d'), 'is_final' => false]);
    }

    public function test_instagram_is_unavailable_without_linked_account(): void
    {
        $company = Company::factory()->create();
        $source = DataSource::create(['company_id' => $company->id, 'provider' => Provider::Instagram, 'status' => SourceStatus::Pending,
            'connection_id' => Connection::create(['company_id' => $company->id, 'provider' => 'facebook', 'access_token' => 't'])->id]);

        $result = app(ConnectionTester::class)->test($source);

        $this->assertFalse($result['ok']);
        $this->assertSame(SourceStatus::Unavailable, $source->fresh()->status);
    }
}
