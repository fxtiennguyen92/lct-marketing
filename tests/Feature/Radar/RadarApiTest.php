<?php

namespace Tests\Feature\Radar;

use App\Models\Company;
use App\Models\User;
use App\Modules\Radar\Models\AiCall;
use App\Modules\Radar\Models\Command;
use App\Modules\Radar\Models\CompanyModule;
use App\Modules\Radar\Models\Idea;
use App\Modules\Radar\Models\Industry;
use App\Modules\Radar\Models\Plan;
use App\Modules\Radar\Models\Profile;
use App\Modules\Radar\Models\RawItem;
use App\Modules\Radar\Models\Run;
use App\Modules\Radar\Models\Score;
use App\Modules\Radar\Models\Source;
use App\Modules\Radar\Models\Trend;
use App\Modules\Radar\Support\Signature;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class RadarApiTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'radar-test-secret';

    protected function setUp(): void
    {
        parent::setUp();
        config(['radar.secret' => self::SECRET]);
    }

    /** Gửi request đã ký giống hệt cách radar (Python) ký. */
    private function signed(string $method, string $endpoint, array $data = []): TestResponse
    {
        $body = $method === 'GET' ? '' : json_encode($data, JSON_UNESCAPED_UNICODE);
        $ts = (string) time();
        $headers = [
            'X-Radar-Timestamp' => $ts,
            'X-Radar-Signature' => Signature::sign(self::SECRET, $ts, $method, $endpoint, $body),
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ];

        return $this->call($method, '/radar-api'.$endpoint, [], [], [], $this->transformHeadersToServerVars($headers), $body);
    }

    public function test_signature_matches_shared_vector(): void
    {
        // Cùng bộ giá trị với tests/test_signature.py của repo lct-marketing-radar
        $this->assertSame(
            '24eb00e529652b6edc556a4e00521904141604bf843bb98ee6905f3e421e1e57',
            Signature::sign('radar-test-secret', '1700000000', 'POST', '/raw-items', '{"a":1}'),
        );
    }

    public function test_api_rejects_bad_or_missing_signature(): void
    {
        $this->getJson('/radar-api/config')->assertUnauthorized();
        $this->getJson('/radar-api/config', ['X-Radar-Timestamp' => (string) time(), 'X-Radar-Signature' => 'sai'])->assertUnauthorized();

        // Chữ ký đúng nhưng quá hạn
        $old = (string) (time() - 3600);
        $this->getJson('/radar-api/config', ['X-Radar-Timestamp' => $old, 'X-Radar-Signature' => Signature::sign(self::SECRET, $old, 'GET', '/config', '')])->assertUnauthorized();
    }

    public function test_api_is_off_without_secret(): void
    {
        config(['radar.secret' => '']);
        $this->getJson('/radar-api/config')->assertNotFound();
    }

    public function test_config_lists_enabled_companies_with_profile_sources_and_feedback(): void
    {
        $industry = Industry::create(['slug' => 'fnb', 'name' => 'F&B']);
        $on = Company::factory()->create(['name' => 'Tiệm bánh A']);
        Company::factory()->create(['name' => 'Không bật']);
        CompanyModule::create(['company_id' => $on->id, 'module' => 'radar']);
        Profile::create(['company_id' => $on->id, 'industry_id' => $industry->id, 'niche' => 'bánh kem']);
        Source::create(['type' => 'rss', 'value' => 'https://example.vn/rss']);
        Source::create(['industry_id' => $industry->id, 'type' => 'keyword', 'value' => 'bánh kem']);
        Source::create(['company_id' => $on->id, 'type' => 'hashtag', 'value' => 'banhkemdanang']);
        $trend = Trend::create(['key' => 'tt_hashtag:x', 'label' => '#x', 'kind' => 'hashtag', 'is_hidden' => true]);
        Score::create(['company_id' => $on->id, 'trend_id' => $trend->id, 'status' => 'skipped']);

        $res = $this->signed('GET', '/config')->assertOk();

        $this->assertSame(['Tiệm bánh A'], collect($res->json('companies'))->pluck('name')->all());
        $this->assertSame('bánh kem', $res->json('companies.0.profile.niche'));
        $this->assertSame('F&B', $res->json('companies.0.profile.industry'));
        $this->assertSame(['system', 'industry', 'company'], collect($res->json('sources'))->pluck('scope')->all());
        $this->assertSame('skipped', $res->json('companies.0.feedback.0.status'));
        $this->assertSame(['tt_hashtag:x'], $res->json('hidden_trend_keys'));
    }

    public function test_full_ingest_flow_is_idempotent_and_keeps_admin_changes(): void
    {
        $industry = Industry::create(['slug' => 'my-pham', 'name' => 'Mỹ phẩm']);
        $company = Company::factory()->create();
        $runUuid = (string) Str::uuid();

        $this->signed('POST', '/runs', ['uuid' => $runUuid, 'trigger' => 'manual', 'host' => 'pc', 'status' => 'running', 'started_at' => now()->toIso8601String()])->assertOk();

        $raw = ['run_uuid' => $runUuid, 'items' => [[
            'source' => 'creative_center', 'kind' => 'hashtag', 'external_key' => 'VN:7:skincare',
            'collected_at' => now()->toIso8601String(), 'industry_slug' => 'my-pham',
            'title' => '#skincare', 'metric' => 1200000, 'payload' => ['hashtag_name' => 'skincare', 'rank' => 1, 'trend' => [['time' => 1764547200, 'value' => 0.5]]],
        ]]];
        $this->signed('POST', '/raw-items', $raw)->assertOk()->assertJson(['saved' => 1]);
        $this->signed('POST', '/raw-items', $raw)->assertOk(); // gửi lại không nhân đôi
        $this->assertSame(1, RawItem::count());
        $this->assertSame($industry->id, RawItem::first()->industry_id);

        $trendPayload = ['run_uuid' => $runUuid, 'trends' => [[
            'key' => 'tt_hashtag:skincare', 'label' => '#skincare', 'kind' => 'hashtag', 'industry_slug' => 'my-pham',
            'velocity' => 0.45, 'stage' => 'rising', 'latest_value' => 1200000, 'post_before' => now()->addDays(5)->toDateString(),
            'sources' => ['creative_center'],
            'points' => [['date' => now()->subDay()->toDateString(), 'value' => 0.4], ['date' => now()->toDateString(), 'value' => 0.6]],
            'raw_refs' => [['source' => 'creative_center', 'kind' => 'hashtag', 'external_key' => 'VN:7:skincare', 'collected_date' => now()->toDateString()]],
        ]]];
        $this->signed('POST', '/trends', $trendPayload)->assertOk()->assertJson(['saved' => 1]);
        $trend = Trend::firstOrFail();
        $trend->update(['is_hidden' => true, 'admin_note' => 'ghi chú']);
        $this->signed('POST', '/trends', $trendPayload)->assertOk();
        $trend->refresh();
        $this->assertTrue($trend->is_hidden, 'radar gửi lại không được bỏ ẩn trend');
        $this->assertSame('ghi chú', $trend->admin_note);
        $this->assertSame(2, $trend->points()->count());
        $this->assertSame(1, $trend->rawItems()->count());

        $scorePayload = ['run_uuid' => $runUuid, 'scores' => [['company_id' => $company->id, 'trend_key' => 'tt_hashtag:skincare', 'similarity' => 0.7, 'ai_score' => 8, 'final_score' => 0.78, 'ai_reason' => 'Hợp']]];
        $this->signed('POST', '/scores', $scorePayload)->assertOk()->assertJson(['saved' => 1]);
        Score::first()->update(['status' => 'used']);
        $this->signed('POST', '/scores', $scorePayload)->assertOk();
        $this->assertSame('used', Score::first()->status, 'phản hồi của người dùng phải được giữ');

        $this->signed('POST', '/plans', ['run_uuid' => $runUuid, 'plans' => [['company_id' => $company->id, 'month' => now()->addMonthNoOverflow()->startOfMonth()->toDateString(), 'summary' => 'Tập trung review', 'pillars' => [['name' => 'Review', 'share' => 40]], 'items' => [['date' => now()->addMonthNoOverflow()->startOfMonth()->toDateString(), 'channel' => 'TikTok', 'title' => 'Bài 1', 'type' => 'fixed']]]]])->assertOk();
        $this->assertSame(1, Plan::count());

        $ideaPayload = ['run_uuid' => $runUuid, 'ideas' => [['external_key' => 'idea:1', 'company_id' => $company->id, 'trend_key' => 'tt_hashtag:skincare', 'title' => 'Routine 15 giây', 'hashtags' => ['skincare'], 'plan_month' => now()->addMonthNoOverflow()->toDateString()]]];
        $this->signed('POST', '/ideas', $ideaPayload)->assertOk();
        Idea::first()->update(['status' => 'used']);
        $this->signed('POST', '/ideas', $ideaPayload)->assertOk();
        $this->assertSame(1, Idea::count());
        $this->assertSame('used', Idea::first()->status);
        $this->assertSame($trend->id, Idea::first()->trend_id);
        $this->assertSame(Plan::first()->id, Idea::first()->plan_id);

        config(['radar.ai.prices' => ['claude-haiku-5-5' => ['input' => 1, 'output' => 5]]]);
        $this->signed('POST', '/ai-calls', ['run_uuid' => $runUuid, 'calls' => [['external_key' => 'call:1', 'purpose' => 'score', 'model' => 'claude-haiku-5-5', 'input_tokens' => 1000000, 'output_tokens' => 100000, 'prompt' => 'p', 'response' => 'r']]])->assertOk();
        $this->assertEqualsWithDelta(1.5, AiCall::first()->cost_usd, 0.0001);

        $this->signed('POST', '/runs', ['uuid' => $runUuid, 'status' => 'success', 'finished_at' => now()->toIso8601String(), 'steps' => [
            ['step' => 'collect:creative_center', 'status' => 'ok', 'records' => 1],
            ['step' => 'pipeline:score', 'status' => 'ok', 'records' => 1],
        ]])->assertOk();
        $run = Run::firstOrFail();
        $this->assertSame('success', $run->status);
        $this->assertSame(2, $run->steps()->count());
        $this->assertSame($run->id, RawItem::first()->run_id);
    }

    public function test_raw_items_keep_radar_local_date(): void
    {
        // 06:30 giờ Việt Nam = 23:30 UTC hôm trước: ngày thu phải là ngày ở Việt Nam
        $this->signed('POST', '/raw-items', ['items' => [[
            'source' => 'news', 'kind' => 'article', 'external_key' => 'a1', 'collected_at' => '2026-12-04T06:30:00+07:00', 'payload' => [],
        ]]])->assertOk();
        $this->assertSame('2026-12-04', RawItem::first()->collected_date->toDateString());
    }

    public function test_commands_are_claimed_once_and_finished(): void
    {
        $admin = User::factory()->admin()->create();
        $cmd = Command::create(['type' => 'run_all', 'requested_by' => $admin->id]);

        $this->signed('POST', '/commands/next')->assertOk()->assertJsonPath('command.id', $cmd->id);
        $this->signed('POST', '/commands/next')->assertOk()->assertJsonPath('command', null);
        $this->signed('POST', "/commands/{$cmd->id}/finish", ['status' => 'done', 'result' => ['records' => 10]])->assertOk();
        $this->assertSame('done', $cmd->fresh()->status);
    }
}
