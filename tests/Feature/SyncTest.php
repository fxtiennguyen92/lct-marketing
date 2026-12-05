<?php

namespace Tests\Feature;

use App\Enums\Provider;
use App\Enums\SourceStatus;
use App\Integrations\ConnectionTester;
use App\Integrations\Sync\MetricWriter;
use App\Integrations\Sync\SyncService;
use App\Models\Company;
use App\Models\DataSource;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = ['oauth2.googleapis.com/token' => ['access_token' => 'sa-token', 'expires_in' => 3600]];

    private function googleSource(Provider $provider = Provider::Ga4): DataSource
    {
        $this->configureServiceAccount();

        return DataSource::create([
            'company_id' => Company::factory()->create()->id,
            'provider' => $provider,
            'external_id' => $provider === Provider::Ga4 ? '123' : 'sc-domain:example.vn',
            'status' => SourceStatus::Connected,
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

        // Lượt đồng bộ sau (mỗi lượt một MetricWriter mới)
        (new MetricWriter(3))->writeMetrics($source, [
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
        Http::fake(self::TOKEN + [
            'analyticsdata.googleapis.com/*' => function (Request $request) use ($day) {
                $row = ['dimensionValues' => [['value' => $day]], 'metricValues' => array_fill(0, count($request['metrics']), ['value' => '10'])];
                if (count($request['dimensions']) === 2) {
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

    public function test_new_ga4_breakdown_is_backfilled_once(): void
    {
        $source = $this->googleSource();
        // Nguồn đã đồng bộ từ trước (có số liệu đã chốt) nhưng chưa có chiều "hour"
        DB::table('metrics_daily')->insert(['data_source_id' => $source->id, 'date' => CarbonImmutable::today()->subDays(10)->format('Y-m-d'), 'metric' => 'sessions',
            'dimension' => '', 'dimension_value' => '', 'dimension_hash' => '', 'value' => 5, 'is_final' => true, 'fetched_at' => now()]);
        $starts = [];
        Http::fake(self::TOKEN + [
            'analyticsdata.googleapis.com/*' => function (Request $request) use (&$starts) {
                $starts[$request['dimensions'][1]['name'] ?? 'total'] = $request['dateRanges'][0]['startDate'];

                return Http::response(['rows' => [['dimensionValues' => [['value' => CarbonImmutable::today()->subDays(60)->format('Ymd')], ['value' => '20']],
                    'metricValues' => array_fill(0, count($request['metrics']), ['value' => '7'])]]]);
            },
        ]);

        app(SyncService::class)->run($source);
        $backfill = CarbonImmutable::today()->subDays(config('integrations.backfill_days'))->format('Y-m-d');
        $this->assertSame($backfill, $starts['hour'], 'chiều mới lấy lùi đủ 90 ngày');
        $this->assertGreaterThan($backfill, $starts['total'], 'các phần khác chỉ lấy cửa sổ ghi đè');
        $this->assertDatabaseHas('metrics_daily', ['data_source_id' => $source->id, 'dimension' => 'hour', 'dimension_value' => '20', 'metric' => 'sessions']);

        // Lần sau đã có dữ liệu giờ → không lấy lùi nữa
        app(SyncService::class)->run($source->fresh());
        $this->assertGreaterThan($backfill, $starts['hour']);
    }

    public function test_ga4_sync_stores_ai_traffic_under_own_dimensions(): void
    {
        $source = $this->googleSource();
        $day = CarbonImmutable::yesterday()->format('Ymd');
        Http::fake(self::TOKEN + [
            'analyticsdata.googleapis.com/*' => function (Request $request) use ($day) {
                $row = ['dimensionValues' => [['value' => $day]], 'metricValues' => array_fill(0, count($request['metrics']), ['value' => '4'])];
                if (count($request['dimensions']) === 2) {
                    // Report có bộ lọc AI chỉ trả về nguồn AI; report thường trả về cả nguồn khác
                    $row['dimensionValues'][] = ['value' => isset($request['dimensionFilter']) ? 'chatgpt.com' : 'google'];
                }

                return Http::response(['rows' => [$row]]);
            },
        ]);

        $run = app(SyncService::class)->run($source);

        $this->assertSame('success', $run->status, (string) $run->error);
        Http::assertSent(function (Request $request) {
            $or = $request['dimensionFilter']['orGroup']['expressions'] ?? [];

            return ($request['dimensions'][1]['name'] ?? null) === 'sessionSource'
                && ($or[0]['filter']['stringFilter']['value'] ?? null) === 'AI Assistant'
                && str_contains($or[1]['filter']['stringFilter']['value'] ?? '', 'perplexity');
        });
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'sessions', 'dimension' => 'aiSessionSource', 'dimension_value' => 'chatgpt.com']);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'keyEvents', 'dimension' => 'aiLandingPage', 'dimension_value' => 'chatgpt.com']);
        $this->assertDatabaseHas('metrics_daily', ['dimension' => 'sessionSource', 'dimension_value' => 'google']);
        $this->assertDatabaseMissing('metrics_daily', ['dimension' => 'sessionSource', 'dimension_value' => 'chatgpt.com']);
    }

    public function test_rejected_service_account_marks_source_needs_auth(): void
    {
        $source = $this->googleSource();
        Http::fake(['oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant', 'error_description' => 'Invalid JWT Signature.'], 400)]);

        $run = app(SyncService::class)->run($source);

        $this->assertSame('failed', $run->status);
        $this->assertSame(SourceStatus::NeedsAuth, $source->fresh()->status);
    }

    public function test_service_account_token_is_reused(): void
    {
        $source = $this->googleSource();
        Http::fake(self::TOKEN + ['analyticsdata.googleapis.com/*' => Http::response(['rows' => [['metricValues' => [['value' => '42']]]]])]);

        $this->assertTrue(app(ConnectionTester::class)->test($source)['ok']);
        $this->assertTrue(app(ConnectionTester::class)->test($source)['ok']);

        Http::assertSentCount(3); // 1 lần xin token + 2 lần gọi GA4
    }

    public function test_network_timeout_gives_clear_message_instead_of_hanging(): void
    {
        $source = $this->googleSource();
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 10001 milliseconds'));

        $result = app(ConnectionTester::class)->test($source);

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('Không kết nối được tới Google', $result['message']);
        $this->assertStringContainsString('quá thời gian chờ', $result['message']);
    }

    public function test_missing_service_account_needs_setup(): void
    {
        $source = DataSource::create(['company_id' => Company::factory()->create()->id, 'provider' => Provider::Ga4, 'external_id' => '1', 'status' => SourceStatus::Connected]);

        $result = app(ConnectionTester::class)->test($source);

        $this->assertFalse($result['ok']);
        $this->assertSame(SourceStatus::NeedsAuth, $source->fresh()->status);
    }

    public function test_gsc_sync_writes_queries(): void
    {
        $source = $this->googleSource(Provider::Gsc);
        Http::fake(self::TOKEN + [
            'www.googleapis.com/webmasters/*' => function (Request $request) {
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

    public function test_facebook_sync_writes_video_metrics_and_follower_split(): void
    {
        $source = DataSource::create([
            'company_id' => Company::factory()->create()->id, 'provider' => Provider::Facebook,
            'external_id' => 'PAGE1', 'page_token' => 'page-token', 'status' => SourceStatus::Connected,
        ]);
        $day = CarbonImmutable::today()->subDays(5);
        $endTime = $day->addDay()->format('Y-m-d').'T08:00:00+0000';

        Http::fake([
            'graph.facebook.com/*/PAGE1/insights*' => function (Request $request) use ($endTime) {
                // Dạng Meta trả thực tế: mỗi nhóm của breakdown là một dòng riêng
                $values = match ($breakdown = $request['breakdown'] ?? null) {
                    'is_from_followers' => [['value' => 300, $breakdown => '1'], ['value' => 700, $breakdown => '0']],
                    // Dạng cũ (gộp) vẫn đọc được
                    'is_from_ads' => [['value' => ['false' => 900, 'true' => 100]]],
                    default => [['value' => match ($request['metric']) {
                        'page_video_views' => 250,
                        'page_video_view_time' => 2500000,
                        default => 1000,
                    }]],
                };

                return Http::response(['data' => [['name' => $request['metric'], 'values' => array_map(fn ($v) => $v + ['end_time' => $endTime], $values)]]]);
            },
            'graph.facebook.com/*/PAGE1/posts*' => Http::response(['data' => [[
                'id' => 'PAGE1_V1', 'message' => 'Video', 'created_time' => CarbonImmutable::today()->subDays(6)->toIso8601String(),
                'status_type' => 'added_video', 'permalink_url' => 'https://facebook.com/x/videos/1',
            ]]]),
            'graph.facebook.com/*/PAGE1_V1/insights*' => function (Request $request) use ($endTime) {
                if (($request['breakdown'] ?? '') === 'is_from_followers') {
                    return Http::response(['data' => [['name' => 'post_media_view', 'period' => 'lifetime', 'values' => [['value' => 120, 'is_from_followers' => '1'], ['value' => 380, 'is_from_followers' => '0']]]]]);
                }
                if (($request['metric'] ?? '') === 'post_video_views_60s_excludes_shorter') {
                    return Http::response(['data' => [['name' => 'post_video_views_60s_excludes_shorter', 'values' => [['value' => 42, 'end_time' => $endTime]]]]]);
                }

                return Http::response(['data' => [['name' => 'post_media_view', 'values' => [['value' => 500]]]]]);
            },
        ]);

        $run = app(SyncService::class)->run($source, $day, $day);
        $this->assertSame('success', $run->status, (string) $run->error);

        $date = $day->format('Y-m-d');
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'page_video_views', 'date' => $date, 'value' => 250]);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'page_video_view_time', 'date' => $date, 'value' => 2500000]);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'fb_video_views_60s', 'date' => $date, 'value' => 42]);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'page_media_view', 'dimension' => 'is_from_followers', 'dimension_value' => '1', 'value' => 300]);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'page_media_view', 'dimension' => 'is_from_followers', 'dimension_value' => '0', 'value' => 700]);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'page_media_view', 'dimension' => 'is_from_ads', 'dimension_value' => '1', 'value' => 100]);
        $this->assertDatabaseHas('social_post_metrics_daily', ['views' => 500, 'views_followers' => 120, 'views_non_followers' => 380]);
    }

    public function test_new_metric_can_fill_days_already_final_for_other_metrics(): void
    {
        $source = DataSource::create(['company_id' => Company::factory()->create()->id, 'provider' => Provider::Facebook, 'external_id' => 'P', 'status' => SourceStatus::Connected]);
        $old = CarbonImmutable::today()->subDays(30)->format('Y-m-d');
        $writer = new MetricWriter(3);

        $writer->writeMetrics($source, [['date' => $old, 'metric' => 'page_media_view', 'value' => 10]]);
        (new MetricWriter(3))->writeMetrics($source, [
            ['date' => $old, 'metric' => 'page_media_view', 'value' => 99],   // đã chốt → giữ 10
            ['date' => $old, 'metric' => 'page_video_views', 'value' => 5],   // chỉ số mới → được ghi
        ]);

        $this->assertDatabaseHas('metrics_daily', ['metric' => 'page_media_view', 'date' => $old, 'value' => 10]);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'page_video_views', 'date' => $old, 'value' => 5]);
    }

    public function test_backfill_writes_every_metric_and_breakdown_of_final_days(): void
    {
        $source = $this->googleSource();
        $day = CarbonImmutable::today()->subDays(20)->format('Ymd');
        Http::fake(self::TOKEN + [
            'analyticsdata.googleapis.com/*' => function (Request $request) use ($day) {
                $row = ['dimensionValues' => [['value' => $day]], 'metricValues' => array_fill(0, count($request['metrics']), ['value' => '10'])];
                if (count($request['dimensions']) === 2) {
                    $row['dimensionValues'][] = ['value' => 'Organic Search'];
                }

                return Http::response(['rows' => [$row]]);
            },
        ]);

        $d = CarbonImmutable::today()->subDays(20);
        app(SyncService::class)->run($source, $d, $d);

        // Ngày đã chốt: tổng ghi trước, các breakdown ghi sau vẫn phải có
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'sessions', 'dimension' => '', 'is_final' => true]);
        $this->assertDatabaseHas('metrics_daily', ['metric' => 'sessions', 'dimension' => 'sessionDefaultChannelGroup', 'is_final' => true]);
    }

    public function test_demo_sources_are_never_synced_or_marked_as_error(): void
    {
        Http::fake();
        $source = DataSource::create(['company_id' => Company::factory()->create()->id, 'provider' => Provider::Ga4, 'external_id' => 'demo-ga4', 'status' => SourceStatus::Connected]);

        $this->artisan('sources:sync')->assertSuccessful();
        $run = app(SyncService::class)->run($source);
        app(ConnectionTester::class)->test($source);

        $this->assertSame('skipped', $run->status);
        $this->assertSame(SourceStatus::Connected, $source->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_instagram_is_unavailable_without_linked_account(): void
    {
        $source = DataSource::create(['company_id' => Company::factory()->create()->id, 'provider' => Provider::Instagram, 'status' => SourceStatus::Pending]);

        $result = app(ConnectionTester::class)->test($source);

        $this->assertFalse($result['ok']);
        $this->assertSame(SourceStatus::Unavailable, $source->fresh()->status);
    }
}
