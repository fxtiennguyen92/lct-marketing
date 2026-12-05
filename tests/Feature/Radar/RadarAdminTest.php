<?php

namespace Tests\Feature\Radar;

use App\Enums\Role;
use App\Models\Company;
use App\Models\CompanyModule;
use App\Models\User;
use App\Modules\Radar\Database\RadarSeeder;
use App\Modules\Radar\Models\AiCall;
use App\Modules\Radar\Models\Idea;
use App\Modules\Radar\Models\Industry;
use App\Modules\Radar\Models\Plan;
use App\Modules\Radar\Models\Profile;
use App\Modules\Radar\Models\RawItem;
use App\Modules\Radar\Models\Run;
use App\Modules\Radar\Models\Score;
use App\Modules\Radar\Models\Source;
use App\Modules\Radar\Models\Trend;
use App\Modules\Radar\Support\AiClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class RadarAdminTest extends TestCase
{
    use RefreshDatabase;

    private function sampleData(): array
    {
        $this->seed(RadarSeeder::class);
        $industry = Industry::where('slug', 'fnb')->firstOrFail();
        $company = Company::factory()->create(['name' => 'Tiệm bánh Sen']);
        CompanyModule::create(['company_id' => $company->id, 'module' => 'radar']);
        $run = Run::create(['uuid' => (string) Str::uuid(), 'status' => 'success', 'started_at' => now()->subHour(), 'finished_at' => now()]);
        $run->steps()->create(['step' => 'collect:creative_center', 'status' => 'ok', 'records' => 1]);
        $raw = RawItem::create([
            'source' => 'creative_center', 'kind' => 'hashtag', 'external_key' => 'VN:7:banhkem', 'collected_date' => now()->toDateString(),
            'collected_at' => now(), 'industry_id' => $industry->id, 'title' => '#banhkem', 'metric' => 5000,
            'payload' => ['hashtag_name' => 'banhkem', 'rank' => 3, 'industry_info' => ['value' => 'Food & Beverage'], 'trend' => [['time' => now()->subDay()->timestamp, 'value' => 0.3], ['time' => now()->timestamp, 'value' => 0.9]]],
            'run_id' => $run->id,
        ]);
        $trend = Trend::create(['key' => 'tt_hashtag:banhkem', 'label' => '#banhkem', 'kind' => 'hashtag', 'industry_id' => $industry->id, 'stage' => 'rising', 'velocity' => 0.8, 'post_before' => now()->addDays(4), 'sources' => ['creative_center']]);
        $trend->points()->create(['date' => now()->toDateString(), 'value' => 0.9]);
        $trend->rawItems()->attach($raw->id);
        $score = Score::create(['company_id' => $company->id, 'trend_id' => $trend->id, 'similarity' => 0.6, 'ai_score' => 8, 'final_score' => 0.8, 'ai_reason' => 'Hợp với tiệm bánh']);
        $plan = Plan::create(['company_id' => $company->id, 'month' => now()->startOfMonth(), 'summary' => 'Kế hoạch', 'pillars' => [['name' => 'Sản phẩm', 'share' => 50]], 'items' => [['date' => now()->toDateString(), 'channel' => 'TikTok', 'title' => 'Video làm bánh', 'type' => 'fixed'], ['date' => now()->addDay()->toDateString(), 'channel' => 'TikTok', 'title' => 'Ô trend', 'type' => 'trend_slot']]]);
        $idea = Idea::create(['external_key' => 'i1', 'company_id' => $company->id, 'trend_id' => $trend->id, 'plan_id' => $plan->id, 'title' => 'Bánh kem bắp 15 giây', 'hook' => 'Bạn đã thử chưa?', 'script' => 'Cảnh 1…', 'caption' => 'Ngon', 'hashtags' => ['banhkem'], 'post_before' => now()->addDays(3)]);
        $call = AiCall::create(['run_id' => $run->id, 'company_id' => $company->id, 'purpose' => 'score', 'model' => 'claude-haiku-5-5', 'prompt' => 'prompt', 'response' => '{}', 'input_tokens' => 100, 'output_tokens' => 50, 'called_at' => now()]);

        return compact('industry', 'company', 'run', 'raw', 'trend', 'score', 'plan', 'idea', 'call');
    }

    public function test_admin_sees_every_radar_page(): void
    {
        $d = $this->sampleData();
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        $this->get(route('radar.admin.overview'))->assertOk()->assertSee('Dữ liệu thô theo nguồn');
        foreach (array_keys(config('radar.sources')) as $source) {
            $this->get(route('radar.admin.raw', $source))->assertOk();
        }
        $this->get(route('radar.admin.raw', ['creative_center', 'kind' => 'hashtag']))->assertOk()->assertSee('#banhkem');
        $this->get(route('radar.admin.raw.export', ['creative_center', 'kind' => 'hashtag']))->assertOk()->assertDownload();
        $this->get(route('radar.admin.raw.item', $d['raw']))->assertOk()->assertSee('hashtag_name');
        $this->get(route('radar.admin.trends'))->assertOk()->assertSee('#banhkem');
        $this->get(route('radar.admin.trends.export'))->assertOk();
        $this->get(route('radar.admin.trends.show', $d['trend']))->assertOk()->assertSee('Tiệm bánh Sen');
        $this->get(route('radar.admin.scores'))->assertOk()->assertSee('Hợp với tiệm bánh');
        $this->get(route('radar.admin.ideas'))->assertOk()->assertSee('Bánh kem bắp 15 giây');
        $this->get(route('radar.admin.plans'))->assertOk();
        $this->get(route('radar.admin.plans.show', $d['plan']))->assertOk()->assertSee('Video làm bánh');
        $this->get(route('radar.admin.runs'))->assertOk();
        $this->get(route('radar.admin.runs.show', $d['run']))->assertOk()->assertSee('collect:creative_center');
        $this->get(route('radar.admin.ai-calls'))->assertOk();
        $this->get(route('radar.admin.ai-calls.show', $d['call']))->assertOk()->assertSee('prompt');
        $this->get(route('radar.admin.lab'))->assertOk();
        $this->get(route('radar.admin.config'))->assertOk()->assertSee('Tiệm bánh Sen');
        $this->get(route('radar.admin.industries.edit', $d['industry']))->assertOk();
        $this->get(route('radar.admin.companies.edit', $d['company']))->assertOk();

        // Trang Radar của công ty: admin luôn thấy
        $admin->update(['current_company_id' => $d['company']->id]);
        $this->get(route('radar.company.show'))->assertRedirect(route('radar.company.trends'));
        $this->get(route('radar.company.trends'))->assertOk()->assertSee('#banhkem')->assertSee('Hợp với tiệm bánh');
        $this->get(route('radar.company.ideas'))->assertOk()->assertSee('Bánh kem bắp 15 giây');
        $this->get(route('radar.company.plans'))->assertOk()->assertSee('Video làm bánh');
        $this->get('/')->assertSee(route('radar.admin.overview'));
    }

    public function test_only_admin_can_operate_and_customers_wait_for_switch(): void
    {
        $d = $this->sampleData();
        $manager = User::factory()->create(['role' => Role::Manager]);
        $customer = User::factory()->create(['role' => Role::User, 'current_company_id' => $d['company']->id]);
        $d['company']->users()->attach($customer);

        $this->actingAs($manager)->get(route('radar.admin.overview'))->assertForbidden();

        config(['radar.customer_access' => false]);
        $this->actingAs($customer)->get(route('radar.company.trends'))->assertForbidden();

        config(['radar.customer_access' => true]);
        $this->actingAs($customer)->get(route('radar.company.trends'))->assertOk()->assertSee('#banhkem');
        $this->actingAs($customer)->get(route('radar.company.ideas'))->assertOk();
        $this->actingAs($customer)->get(route('radar.company.plans'))->assertOk();
        // Menu trái của dashboard có nhóm Radar (gọi '/' một lần duy nhất trong test vì dashboard tự tạo layout ở lần đầu)
        $this->actingAs($customer)->get('/')->assertOk()->assertSee(route('radar.company.trends'))->assertSee('Ý tưởng nội dung')->assertDontSee(route('radar.admin.overview'));

        // Công ty chưa bật module → khách không thấy dù đã mở cho khách
        CompanyModule::query()->delete();
        $this->actingAs($customer)->get(route('radar.company.trends'))->assertForbidden();
    }

    public function test_admin_manages_config_and_trends(): void
    {
        $d = $this->sampleData();
        $this->actingAs(User::factory()->admin()->create());

        $this->patchJson(route('radar.admin.trends.update', $d['trend']), ['is_hidden' => true])->assertOk();
        $this->assertTrue($d['trend']->fresh()->is_hidden);

        $other = Company::factory()->create();
        $this->post(route('radar.admin.companies.module', $other))->assertRedirect();
        $this->assertTrue(CompanyModule::where('company_id', $other->id)->exists());
        $this->put(route('radar.admin.companies.update', $other), ['industry_id' => $d['industry']->id, 'niche' => 'Cà phê', 'channels' => 'TikTok, Facebook'])->assertRedirect();
        $this->assertSame(['TikTok', 'Facebook'], $other->fresh()->load([])->id ? Profile::where('company_id', $other->id)->first()->channels : null);
        $this->post(route('radar.admin.competitors.store', $other), ['name' => 'Đối thủ X', 'facebook_page' => '123'])->assertRedirect();
        $this->post(route('radar.admin.sources.store'), ['type' => 'keyword', 'values' => "cà phê muối\ncà phê trứng", 'company_id' => $other->id])->assertRedirect();
        $this->assertSame(2, Source::where('company_id', $other->id)->count());

        $this->post(route('radar.admin.industries.store'), ['name' => 'Nội thất'])->assertRedirect();
        $industry = Industry::where('name', 'Nội thất')->firstOrFail();
        $this->put(route('radar.admin.industries.update', $industry), ['name' => 'Nội thất', 'seasonal_events' => "Tết | 1 | | 45\nsai dòng", 'banned_terms' => 'rẻ nhất, số 1', 'is_active' => 1])->assertRedirect();
        $industry->refresh();
        // MySQL lưu JSON đã sắp lại thứ tự khoá, nên so giá trị không so thứ tự
        $this->assertEquals([['name' => 'Tết', 'month' => 1, 'day' => null, 'lead_days' => 45]], $industry->seasonal_events);
        $this->assertSame(['rẻ nhất', 'số 1'], $industry->banned_terms);

        $this->post(route('radar.admin.commands.store'), ['type' => 'collect', 'collector' => 'google_trends'])->assertRedirect();
        $this->assertDatabaseHas('radar_commands', ['type' => 'collect', 'status' => 'pending']);
    }

    public function test_feedback_and_rewrite_from_company_page(): void
    {
        $d = $this->sampleData();
        $admin = User::factory()->admin()->create(['current_company_id' => $d['company']->id]);
        $this->actingAs($admin);

        $this->post(route('radar.company.feedback', $d['score']), ['status' => 'skipped'])->assertRedirect();
        $this->assertSame('skipped', $d['score']->fresh()->status);

        config(['radar.ai.api_key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'tool_use', 'name' => 'y_tuong', 'input' => ['ideas' => [[
                'title' => 'Phiên bản mới', 'format' => 'Video 15s', 'channel' => 'TikTok', 'hook' => 'Mở', 'script' => 'Cảnh', 'caption' => 'Cap', 'hashtags' => ['a'],
            ]]]]],
            'usage' => ['input_tokens' => 500, 'output_tokens' => 200],
        ])]);
        $this->post(route('radar.company.ideas.rewrite', $d['idea']), ['instruction' => 'vui hơn'])->assertRedirect();
        $this->assertDatabaseHas('radar_ideas', ['title' => 'Phiên bản mới', 'origin' => 'web', 'trend_id' => $d['trend']->id]);
        $this->assertDatabaseHas('radar_ai_calls', ['purpose' => 'idea_rewrite', 'origin' => 'web', 'input_tokens' => 500]);
        Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', 'test-key') && $r['tool_choice']['name'] === 'y_tuong');
    }

    public function test_lab_scores_trends_with_ai(): void
    {
        $d = $this->sampleData();
        $this->actingAs(User::factory()->admin()->create());
        config(['radar.ai.api_key' => 'test-key']);
        Http::fake(['api.anthropic.com/*' => Http::response([
            'content' => [['type' => 'tool_use', 'name' => 'cham_diem', 'input' => ['scores' => [['trend_id' => $d['trend']->id, 'relevance' => 9, 'fit' => 7, 'reason' => 'Rất hợp']]]]],
            'usage' => ['input_tokens' => 10, 'output_tokens' => 5],
        ])]);

        $this->postJson(route('radar.admin.lab.score'), ['industry_id' => $d['industry']->id, 'niche' => 'tiệm bánh'])
            ->assertOk()->assertJsonPath('rows.0.label', '#banhkem')->assertJsonPath('rows.0.score', 8.2);
        $this->assertTrue(AiClient::configured());
    }

    public function test_prune_and_stale_commands(): void
    {
        $d = $this->sampleData();
        RawItem::create(['source' => 'news', 'kind' => 'article', 'external_key' => 'old', 'collected_date' => now()->subDays(200)->toDateString(), 'collected_at' => now()->subDays(200), 'payload' => []]);
        $this->artisan('radar:prune')->assertSuccessful();
        $this->assertSame(1, RawItem::count());

        $d['run']->update(['finished_at' => now()->subDays(3)]);
        config(['radar.alert_email' => 'ops@example.com']);
        Mail::fake();
        $this->artisan('radar:check-stale')->assertSuccessful();
    }
}
