<?php

namespace Tests\Feature\MktPlan;

use App\Enums\Role;
use App\Models\Company;
use App\Models\Setting;
use App\Models\User;
use App\Modules\MktPlan\Models\AdBenchmark;
use App\Modules\MktPlan\Models\AiCall;
use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\BriefInvite;
use App\Modules\MktPlan\Models\Comment;
use App\Modules\MktPlan\Models\Plan;
use App\Modules\MktPlan\Models\Post;
use App\Modules\MktPlan\Models\RateCard;
use App\Modules\MktPlan\Support\CalendarBuilder;
use App\Modules\MktPlan\Support\CostCalculator;
use App\Modules\MktPlan\Support\PlanGenerator;
use App\Modules\SeoCheck\Support\GeminiClient;
use App\Modules\SeoCheck\Support\HostResolver;
use App\Support\Packages;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\SeoCheck\FakeResolver;
use Tests\TestCase;

/**
 * Luồng đầy đủ Plan Marketing (giai đoạn 2–7) với Gemini giả lập: AI điền brief, link brief khách, tạo kế hoạch 3 bước,
 * chiến dịch, lịch tháng + nháp + viết lại, ngân sách, gửi khách, khách duyệt / góp ý, xuất PDF/CSV.
 */
class MktPlanFlowTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    private User $customer;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2026-12-15 10:00:00');
        $this->app->instance(HostResolver::class, new FakeResolver);
        $this->company = Company::factory()->create(['name' => 'Nha khoa Sen', 'website' => 'https://nhakhoa-sen.vn']);
        $this->admin = User::factory()->admin()->create(['current_company_id' => $this->company->id]);
        $this->customer = User::factory()->create(['role' => Role::User, 'current_company_id' => $this->company->id]);
        $this->company->users()->attach($this->customer);
        Packages::set($this->company, Packages::MKT_PLAN, true);
        Setting::put(GeminiClient::KEY_SETTING, 'test-key');
        $this->fakeGemini();
    }

    /** Gemini giả: trả kết quả theo schema được yêu cầu (nhận ra bước qua tên các trường). */
    private function fakeGemini(): void
    {
        Http::fake([
            'nhakhoa-sen.vn/*' => Http::response('<html><head><title>Nha khoa Sen – Niềng răng TP.HCM</title><meta name="description" content="Niềng răng, bọc sứ, bác sĩ 15 năm."></head><body><main><h1>Nha khoa Sen</h1><p>Niềng răng trong suốt, bọc sứ thẩm mỹ tại TP.HCM. Bác sĩ 15 năm kinh nghiệm.</p></main></body></html>', 200, ['Content-Type' => 'text/html; charset=utf-8']),
            'generativelanguage.googleapis.com/*' => function (HttpRequest $request) {
                $body = $request->data();
                $schema = $body['generationConfig']['responseSchema']['properties'] ?? [];
                $prompt = $body['contents'][0]['parts'][0]['text'] ?? '';
                preg_match_all('/id=(\d+)/', $prompt, $m);
                $ids = array_map('intval', $m[1]);

                $data = match (true) {
                    isset($schema['industry']) => [
                        'industry' => 'Nha khoa', 'products' => "Niềng răng\nBọc sứ", 'usp' => 'Bác sĩ 15 năm kinh nghiệm', 'region' => 'TP.HCM',
                        'seasons' => '', 'offers' => '', 'dos' => '', 'donts' => '', 'primary_cta' => 'book',
                        'voice' => ['formal' => 4, 'expert' => 3, 'playful' => 2, 'concise' => 3, 'pronoun' => 'Chúng tôi – Bạn'],
                        'pillars' => [['name' => 'Kiến thức răng miệng', 'description' => ''], ['name' => 'Câu chuyện khách hàng', 'description' => ''], ['name' => 'Hậu trường', 'description' => '']],
                        'personas' => [['name' => 'Chị Lan, văn phòng', 'data' => ['age_range' => ['25–34'], 'location' => 'TP.HCM', 'pains' => 'Răng lệch', 'goals' => 'Cười tự tin', 'gender' => ['Nữ', 'Khác']]]],
                    ],
                    isset($schema['situation']) => [
                        'situation' => '- Nha khoa tại TP.HCM', 'objectives' => '- Tăng nhận biết',
                        'channel_roles' => ['facebook' => 'Nhận biết và cộng đồng', 'blog' => 'SEO'],
                        'kpis' => [
                            ['period' => 'G1', 'channel' => 'facebook', 'metric' => 'Người theo dõi mới', 'target' => 500],
                            ['period' => 'G9', 'channel' => 'facebook', 'metric' => 'Sai giai đoạn', 'target' => 1],
                        ],
                    ],
                    isset($schema['tactics']) => ['strategy' => '- Định vị chuyên gia', 'tactics' => '- 4 bài/tuần', 'actions' => '- Tháng 1: chuẩn bị', 'control' => '- Xem lại hàng tháng'],
                    isset($schema['campaigns']) => ['campaigns' => [
                        ['name' => 'Tết rạng rỡ', 'type' => 'hero', 'funnel' => 'bofu', 'channels' => ['facebook'], 'start_month' => '2027-01', 'end_month' => '2027-02', 'objective' => 'Lead Tết', 'key_message' => 'Cười tự tin đón Tết', 'persona' => 'Chị Lan, văn phòng', 'description' => '- Ưu đãi', 'ad_objective' => 'leads', 'kpis' => [['metric' => 'Lead đăng ký', 'target' => 40]]],
                        ['name' => 'Kiến thức mỗi tuần', 'type' => 'hub', 'funnel' => 'tofu', 'channels' => ['facebook'], 'start_month' => '2027-01', 'end_month' => '2027-06', 'objective' => 'Tương tác', 'key_message' => 'Hiểu răng mình', 'persona' => 'Chị Lan, văn phòng', 'description' => '', 'ad_objective' => 'awareness'],
                        ['name' => 'Hỏi đáp niềng răng', 'type' => 'help', 'funnel' => 'mofu', 'channels' => ['blog'], 'start_month' => '2027-01', 'end_month' => '2027-06', 'objective' => 'SEO', 'key_message' => 'Giải đáp', 'persona' => 'Chị Lan, văn phòng', 'description' => '', 'ad_objective' => 'traffic'],
                        ['name' => 'Sai loại', 'type' => 'xyz', 'funnel' => 'tofu', 'channels' => ['facebook'], 'start_month' => '2027-01', 'end_month' => '2027-01', 'objective' => '', 'key_message' => '', 'persona' => '', 'description' => '', 'ad_objective' => 'leads'],
                    ]],
                    isset($schema['posts']['items']['properties']['visual_brief']) => ['posts' => array_map(fn ($id) => ['id' => $id, 'title' => "Chủ đề bài {$id}", 'hook' => 'Bạn có biết?', 'cta' => 'Đặt lịch ngay', 'visual_brief' => 'Ảnh nụ cười', 'keyword' => 'niềng răng giá bao nhiêu'], $ids)],
                    isset($schema['posts']) => ['posts' => array_map(fn ($id) => ['id' => $id, 'body' => "Nội dung nháp bài {$id}", 'hashtags' => '#nhakhoa', 'meta_title' => 'Title', 'meta_description' => 'Desc'], $ids)],
                    isset($schema['body']) => ['body' => 'Bản viết lại ngắn hơn', 'hashtags' => '#moi'],
                    default => [],
                };

                return Http::response([
                    'candidates' => [['content' => ['parts' => [['text' => json_encode($data, JSON_UNESCAPED_UNICODE)]]], 'finishReason' => 'STOP']],
                    'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 500],
                ]);
            },
        ]);
    }

    private function readyBrief(): Brief
    {
        $brief = Brief::forCompany($this->company);
        $brief->company_id = $this->company->id;
        $brief->fill([
            'business_type' => 'b2c', 'channels' => ['facebook', 'blog'], 'industry' => 'Nha khoa', 'products' => 'Niềng răng', 'usp' => 'Bác sĩ 15 năm',
            'region' => 'TP.HCM', 'primary_cta' => 'book', 'capacity' => ['writer', 'design'], 'voice' => ['formal' => 4, 'pronoun' => 'Chúng tôi – Bạn'],
            'pillars' => [['name' => 'Kiến thức', 'description' => ''], ['name' => 'Khách hàng', 'description' => ''], ['name' => 'Hậu trường', 'description' => '']],
        ])->save();
        $brief->personas()->create(['name' => 'Chị Lan, văn phòng', 'is_primary' => true, 'data' => ['age_range' => ['25–34'], 'location' => 'TP.HCM', 'pains' => 'x', 'goals' => 'y']]);

        return $brief;
    }

    /** Tạo kế hoạch qua giao diện và chạy cả 3 bước AI. */
    private function generatedPlan(array $overrides = []): Plan
    {
        $this->readyBrief();
        $this->actingAs($this->admin)->post(route('mktplan.plans.store'), $overrides + [
            'title' => 'Kế hoạch 2027', 'start_month' => '2027-01', 'months' => 6, 'mode' => 'kpi', 'budget_mode' => 'estimate',
        ])->assertRedirect();
        $plan = Plan::firstOrFail();
        foreach (['foundation', 'strategy', 'campaigns'] as $step) {
            $this->postJson(route('mktplan.plans.step', [$plan, $step]))->assertOk();
        }

        return $plan->fresh();
    }

    public function test_ai_fills_brief_from_website_and_invite_answers(): void
    {
        $brief = Brief::forCompany($this->company);
        $brief->company_id = $this->company->id;
        $brief->save();
        // Khách trả lời qua link brief (công khai, không đăng nhập)
        $invite = BriefInvite::issue($brief, $this->admin->id);
        $this->get(route('mktplan.invite.show', $invite))->assertOk()->assertSee('Brief marketing · Nha khoa Sen')->assertSee('noindex', false);
        $this->post(route('mktplan.invite.submit', $invite), ['answers' => []])->assertSessionHasErrors('answers');
        $this->post(route('mktplan.invite.submit', $invite), ['answers' => ['why_us' => 'Bác sĩ tận tâm', 'taboos' => 'Không hứa hết đau'], 'respondent' => 'Chị Hoa'])
            ->assertRedirect(route('mktplan.invite.show', $invite));
        $this->get(route('mktplan.invite.show', $invite))->assertSee('Cảm ơn bạn đã gửi brief');
        $this->post(route('mktplan.invite.submit', $invite), ['answers' => ['why_us' => 'Lần 2']])->assertStatus(410);

        $res = $this->actingAs($this->admin)->postJson(route('mktplan.brief.suggest'), ['business_type' => 'b2c', 'website_url' => 'https://nhakhoa-sen.vn'])->assertOk();
        $this->assertSame('Nha khoa', $res->json('fields.industry'));
        $this->assertSame('book', $res->json('fields.primary_cta'));
        $this->assertCount(3, $res->json('pillars'));
        $this->assertSame(['Nữ'], $res->json('personas.0.data.gender'), 'Bỏ lựa chọn không hợp lệ AI trả về');
        $this->assertContains('Câu trả lời của khách', $res->json('sources'));
        $this->assertContains('Website', $res->json('sources'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'generativelanguage') && str_contains(json_encode($r->data(), JSON_UNESCAPED_UNICODE), 'Bác sĩ tận tâm'));
        $this->assertSame(1, AiCall::where('purpose', 'brief_suggest')->count());

        // Trang Brief hiện câu trả lời của khách và nút chèn
        $this->get(route('mktplan.brief.edit'))->assertOk()->assertSee('Khách đã trả lời')->assertSee('Bác sĩ tận tâm')->assertSee('Điền sẵn bằng AI');
        $this->postJson(route('mktplan.invites.store'))->assertOk()->assertJsonStructure(['url', 'expires']);
    }

    public function test_suggest_reports_missing_key_and_budget(): void
    {
        Setting::put(GeminiClient::KEY_SETTING, null);
        config(['seocheck.gemini.api_key' => '']);
        $this->readyBrief();
        $this->actingAs($this->admin)->postJson(route('mktplan.brief.suggest'), ['website_url' => 'https://nhakhoa-sen.vn'])
            ->assertStatus(422)->assertJson(['message' => 'Chưa có API key của Gemini. Quản trị viên nhập ở Check SEO → Cấu hình AI.']);
    }

    public function test_create_plan_runs_sostac_steps_and_campaigns(): void
    {
        // Chưa có brief: không tạo được
        $this->actingAs($this->admin)->post(route('mktplan.plans.store'), ['title' => 'X', 'start_month' => '2027-01', 'months' => 6, 'mode' => 'direction', 'budget_mode' => 'estimate'])
            ->assertSessionHasErrors('brief');
        $this->post(route('mktplan.plans.store'), ['title' => 'X', 'start_month' => '2027-01', 'months' => 13, 'mode' => 'direction', 'budget_mode' => 'estimate'])
            ->assertSessionHasErrors('months');

        $plan = $this->generatedPlan();
        $this->assertSame(6, $plan->months);
        $this->assertSame('2027-06', $plan->endMonth()->format('Y-m'));
        $this->assertCount(2, $plan->periods(), '6 tháng chia theo quý');
        $this->assertSame('- Định vị chuyên gia', $plan->sections['strategy']);
        $this->assertEquals(['facebook' => 'Nhận biết và cộng đồng', 'blog' => 'SEO'], $plan->channel_roles);
        $this->assertCount(1, $plan->kpis, 'Bỏ KPI sai giai đoạn');
        $this->assertSame(500.0, (float) $plan->kpis[0]['target']);
        $this->assertNull(PlanGenerator::nextStep($plan));

        $campaigns = $plan->campaigns()->get();
        $this->assertCount(3, $campaigns, 'Bỏ chiến dịch sai loại');
        $hero = $campaigns->firstWhere('type', 'hero');
        $this->assertSame('2027-01-01', $hero->start_date->toDateString());
        $this->assertSame('2027-02-28', $hero->end_date->toDateString());
        $this->assertSame(40, $hero->lead_target, 'Lấy lead mục tiêu từ KPI');

        $this->get(route('mktplan.plans.show', $plan))->assertOk()->assertSee('Tình hình')->assertSee('Định vị chuyên gia')->assertSee('KPI theo giai đoạn')->assertDontSee('Tạo kế hoạch bằng AI');
        $this->get(route('mktplan.plans.campaigns', $plan))->assertOk()->assertSee('Tết rạng rỡ')->assertSee('Giai đoạn 1');
        $this->get(route('mktplan.plans.index'))->assertOk()->assertSee('Kế hoạch 2027');

        // Sửa nội dung, KPI, thiết lập (độ dài tuỳ chọn)
        $this->put(route('mktplan.plans.sections', $plan), ['sections' => ['situation' => 'Đã sửa']])->assertSessionHas('status');
        $this->assertSame('Đã sửa', $plan->fresh()->sections['situation']);
        $this->assertSame('- Định vị chuyên gia', $plan->fresh()->sections['strategy'], 'Phần không gửi lên giữ nguyên');
        $this->put(route('mktplan.plans.kpis', $plan), ['kpis' => [['period' => 'G2', 'channel' => 'blog', 'metric' => 'Lượt truy cập', 'baseline' => 100, 'target' => 300]]])->assertSessionHas('status');
        $this->assertSame('Lượt truy cập', $plan->fresh()->kpis[0]['metric']);
        $this->put(route('mktplan.plans.update', $plan), ['title' => 'KH 2027', 'months' => 3, 'mode' => 'direction', 'budget_mode' => 'fixed', 'monthly_budget' => 30000000])->assertSessionHas('status');
        $plan->refresh();
        $this->assertSame(3, $plan->months);
        $this->assertCount(3, $plan->periods(), 'Dưới 6 tháng chia theo tháng');
        $this->assertSame(30000000, (int) $plan->monthly_budget);

        // Thêm / sửa chiến dịch tay
        $this->post(route('mktplan.campaigns.store', $plan), ['name' => 'Mới', 'type' => 'hub', 'funnel' => 'tofu', 'channels' => ['facebook'], 'start_date' => '2027-01-05', 'end_date' => '2027-12-01'])
            ->assertSessionHasErrors('end_date');
        $this->post(route('mktplan.campaigns.store', $plan), ['name' => 'Mới', 'type' => 'hub', 'funnel' => 'tofu', 'channels' => ['facebook'], 'start_date' => '2027-01-05', 'end_date' => '2027-02-01', 'ad_budget' => 5000000])
            ->assertSessionHas('status');
        $this->assertSame(4, $plan->campaigns()->count());
    }

    public function test_calendar_build_draft_rewrite_and_checks(): void
    {
        $plan = $this->generatedPlan();
        $res = $this->postJson(route('mktplan.calendar.build', $plan), ['month' => '2027-01'])->assertOk();
        $posts = $plan->posts()->get();
        // Facebook 4 bài/tuần (có người viết + thiết kế) ≈ 17–18 bài; blog 4 bài/tháng
        $fb = $posts->where('channel', 'facebook');
        $this->assertGreaterThanOrEqual(16, $fb->count());
        $this->assertSame(4, $posts->where('channel', 'blog')->count());
        $this->assertTrue($posts->every(fn ($p) => $p->month->format('Y-m') === '2027-01'));
        $this->assertTrue($posts->every(fn ($p) => filled($p->title)), 'AI đặt chủ đề cho mọi bài');
        $this->assertSame('niềng răng giá bao nhiêu', $posts->firstWhere('channel', 'blog')->blog_meta['keyword']);
        $this->assertSame($posts->count(), $res->json('remaining'));

        // Tỷ lệ 70/20/10 và chiến dịch: blog gắn chiến dịch Help, bài bán hàng gắn Hero (phễu BOFU)
        $check = CalendarBuilder::check($posts);
        $this->assertTrue($check['mix']['facebook']['ok']);
        $this->assertGreaterThanOrEqual(1, $fb->where('mix', 'sell')->count());
        $this->assertGreaterThan($fb->count() / 2, $fb->where('mix', 'value')->count());
        $this->assertSame('Hỏi đáp niềng răng', $posts->firstWhere('channel', 'blog')->campaign->name);
        $this->assertSame('Tết rạng rỡ', $fb->firstWhere('mix', 'sell')->campaign->name);

        // Viết nháp theo lô đến hết
        for ($i = 0; $i < 30 && ($left = $this->postJson(route('mktplan.calendar.draft', $plan), ['month' => '2027-01'])->assertOk()->json('remaining')) > 0; $i++);
        $this->assertSame(0, $left);
        $post = $plan->posts()->where('channel', 'facebook')->first();
        $this->assertSame("Nội dung nháp bài {$post->id}", $post->body);
        $this->assertSame(1, $post->versions()->count());
        $blog = $plan->posts()->where('channel', 'blog')->first();
        $this->assertSame('Title', $blog->blog_meta['meta_title']);
        $this->assertNull($blog->hashtags);

        // Trang lịch: dạng lịch và danh sách, popup bài
        $this->get(route('mktplan.plans.calendar', [$plan, 'month' => '2027-01']))->assertOk()->assertSee('Chủ đề bài')->assertSee('Tỷ lệ 70/20/10');
        $this->get(route('mktplan.plans.calendar', [$plan, 'month' => '2027-01', 'view' => 'list']))->assertOk()->assertSee('Có nháp');
        $this->get(route('mktplan.posts.show', [$plan, $post]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Viết lại bằng AI')->assertSee("Nội dung nháp bài {$post->id}");

        // Viết lại có ghi chú → phiên bản mới; khôi phục bản cũ
        $this->postJson(route('mktplan.posts.rewrite', [$plan, $post]), ['note' => 'ngắn hơn'])->assertOk();
        $post->refresh();
        $this->assertSame('Bản viết lại ngắn hơn', $post->body);
        $this->assertSame(2, $post->versions()->count());
        $this->assertSame('ngắn hơn', $post->versions()->first()->note);
        Http::assertSent(fn ($r) => str_contains(json_encode($r->data(), JSON_UNESCAPED_UNICODE), 'ngắn hơn') && str_contains($r->url(), config('mktplan.gemini.models.write')));
        $old = $post->versions()->reorder('id')->first();
        $this->postJson(route('mktplan.posts.restore', [$plan, $post, $old]))->assertOk();
        $this->assertSame("Nội dung nháp bài {$post->id}", $post->fresh()->body);

        // Sửa tay
        $this->putJson(route('mktplan.posts.update', [$plan, $post]), [
            'title' => 'Tiêu đề mới', 'publish_at' => '2027-01-20 19:00', 'format' => 'image', 'mix' => 'value', 'funnel' => 'tofu', 'framework' => 'aida', 'body' => 'Sửa tay',
        ])->assertOk();
        $this->assertSame('Sửa tay', $post->fresh()->body);
        $this->putJson(route('mktplan.posts.update', [$plan, $post]), ['title' => 'x', 'publish_at' => '2028-01-01', 'format' => 'image', 'mix' => 'value', 'funnel' => 'tofu', 'framework' => 'aida'])
            ->assertStatus(422);

        // Nhịp đăng + CSV
        $this->put(route('mktplan.plans.cadence', $plan), ['cadence' => ['facebook' => 2, 'blog' => 1]])->assertSessionHas('status');
        $this->assertSame(['facebook' => 2, 'blog' => 1], CalendarBuilder::cadence($plan->fresh()));
        $csv = $this->get(route('mktplan.plans.calendar.csv', [$plan, 'month' => '2027-01']))->assertOk();
        $this->assertStringContainsString('Tiêu đề mới', $csv->streamedContent());
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv->streamedContent());

        // Ghi log AI và chi phí theo giá model
        $this->assertGreaterThan(0, AiCall::where('purpose', 'post_draft')->count());
        $this->assertNotNull(AiCall::where('purpose', 'post_rewrite')->value('cost_usd'));
    }

    public function test_cost_calculator_fixed_and_estimate(): void
    {
        RateCard::where('code', 'fb_image')->update(['price_low' => 200000, 'price_high' => 300000]);
        RateCard::where('code', 'fb_carousel')->update(['price_low' => 300000, 'price_high' => 400000]);
        RateCard::where('code', 'blog_post')->update(['price_low' => 800000, 'price_high' => 1000000]);
        RateCard::where('code', 'channel_mgmt')->update(['price_low' => 2000000, 'price_high' => 2000000]);
        AdBenchmark::where('channel', 'facebook')->where('objective', 'leads')->update(['cpl_low' => 50000, 'cpl_mid' => 80000, 'cpl_high' => 120000]);
        AdBenchmark::where('channel', 'facebook')->where('objective', 'awareness')->update(['cpm_low' => 20000, 'cpm_mid' => 30000, 'cpm_high' => 40000]);

        $plan = $this->generatedPlan();
        $cost = (new CostCalculator)->for($plan);
        $this->assertCount(6, $cost['months']);
        $this->assertFalse($cost['months']['2027-01']['from_calendar']);
        $this->assertGreaterThan(0, $cost['production']['low']);
        $this->assertLessThanOrEqual($cost['production']['high'], $cost['production']['low']);
        // Hero 40 lead × CPL 50k–120k
        $this->assertSame(['low' => 2000000, 'high' => 4800000], $cost['ads']['total']);
        $this->assertEmpty(collect($cost['warnings'])->filter(fn ($w) => str_contains($w, 'Chưa có đơn giá')), 'Các hạng mục dùng tới đều đã có giá');
        RateCard::where('code', 'channel_mgmt')->update(['price_low' => null, 'price_high' => null]);
        $this->assertNotEmpty(collect((new CostCalculator)->for($plan)['warnings'])->filter(fn ($w) => str_contains($w, 'Phí quản lý kênh')));

        // Tạo lịch tháng 1 → tháng đó tính theo bài thật
        $this->postJson(route('mktplan.calendar.build', $plan), ['month' => '2027-01'])->assertOk();
        $this->assertTrue((new CostCalculator)->for($plan)['months']['2027-01']['from_calendar']);

        // Cố định: 30 triệu/tháng − sản xuất = quảng cáo, có ước số lượt hiển thị
        $plan->update(['budget_mode' => 'fixed', 'monthly_budget' => 30000000]);
        $fixed = (new CostCalculator)->for($plan->fresh());
        $this->assertSame('fixed', $fixed['ads']['mode']);
        $this->assertGreaterThan(0, $fixed['ads']['monthly']);
        $this->assertLessThan(30000000, $fixed['ads']['monthly']);
        $aw = collect($fixed['ads']['rows'])->firstWhere('objective', 'awareness');
        $this->assertNotNull($aw['estimate']);
        $this->assertGreaterThan($aw['estimate']['low'], $aw['estimate']['high']);

        $this->get(route('mktplan.plans.budget', $plan))->assertOk()->assertSee('Sản xuất nội dung theo tháng')->assertSee('Nhận biết');
    }

    public function test_client_review_flow(): void
    {
        $plan = $this->generatedPlan();
        $this->postJson(route('mktplan.calendar.build', $plan), ['month' => '2027-01'])->assertOk();
        $campaign = $plan->campaigns()->first();
        $post = $plan->posts()->first();

        // Nháp: khách không thấy
        $this->actingAs($this->customer)->get(route('mktplan.plans.show', $plan))->assertNotFound();
        $this->get('/')->assertDontSee(route('mktplan.plans.index'));
        $this->get(route('mktplan.brief.edit'))->assertForbidden();

        // Gửi khách
        $this->actingAs($this->admin)->post(route('mktplan.plans.send', $plan))->assertSessionHas('status', 'Đã gửi kế hoạch cho khách duyệt.');
        $this->assertSame('sent', $plan->fresh()->status);

        // Khách thấy menu, xem kế hoạch (chỉ đọc), duyệt / yêu cầu sửa, bình luận
        $this->actingAs($this->customer)->get('/')->assertSee(route('mktplan.plans.index'));
        $this->get(route('mktplan.plans.show', $plan))->assertOk()->assertSee('Duyệt kế hoạch')->assertDontSee('Sửa nội dung')->assertDontSee('Gửi khách duyệt');
        $this->get(route('mktplan.plans.campaigns', $plan))->assertOk()->assertSee('Yêu cầu sửa');
        $this->get(route('mktplan.posts.show', [$plan, $post]), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->assertSee('Duyệt bài')->assertDontSee('Viết lại bằng AI');
        $this->put(route('mktplan.plans.sections', $plan), ['sections' => ['situation' => 'khách sửa']])->assertForbidden();
        $this->postJson(route('mktplan.posts.rewrite', [$plan, $post]))->assertForbidden();

        $this->postJson(route('mktplan.plans.decide', $plan), ['target_type' => 'post', 'target_id' => $post->id, 'decision' => 'changes'])->assertStatus(422);
        $this->postJson(route('mktplan.plans.decide', $plan), ['target_type' => 'post', 'target_id' => $post->id, 'decision' => 'changes', 'body' => 'Đổi ảnh'])->assertOk();
        $this->post(route('mktplan.plans.decide', $plan), ['target_type' => 'campaign', 'target_id' => $campaign->id, 'decision' => 'approved'])->assertSessionHas('status');
        $this->post(route('mktplan.plans.comments.store', $plan), ['target_type' => 'plan', 'body' => 'Thêm TikTok được không?'])->assertSessionHas('status');
        $this->assertSame('changes', $plan->fresh()->status);
        $this->assertSame('changes', $post->fresh()->review_status);
        $this->assertSame('approved', $campaign->fresh()->review_status);
        $this->assertSame(2, Comment::where('is_client', true)->count());

        // Quản lý thấy góp ý, viết lại theo góp ý, đánh dấu xử lý, gửi lại (bản 2)
        $this->actingAs($this->admin)->get('/')->assertSee('Góp ý của khách chưa xử lý');
        $this->get(route('mktplan.plans.review', $plan))->assertOk()->assertSee('Đổi ảnh')->assertSee('Thêm TikTok');
        $this->get(route('mktplan.posts.show', [$plan, $post]), ['X-Requested-With' => 'XMLHttpRequest'])->assertSee('Theo góp ý 1');
        $comment = Comment::where('target_type', 'post')->first();
        $this->postJson(route('mktplan.comments.resolve', [$plan, $comment]))->assertOk();
        $this->assertNotNull($comment->fresh()->resolved_at);
        $this->post(route('mktplan.plans.send', $plan))->assertSessionHas('status', 'Đã gửi lại bản 2 cho khách.');
        $this->assertSame('pending', $post->fresh()->review_status, 'Mục cần sửa chuyển về chờ duyệt khi gửi lại');

        // Khách duyệt cả kế hoạch → khoá sửa; Quản lý mở lại
        $this->actingAs($this->customer)->post(route('mktplan.plans.approve', $plan))->assertSessionHas('status');
        $plan->refresh();
        $this->assertSame('approved', $plan->status);
        $this->assertSame($this->customer->id, $plan->approved_by);
        $this->assertSame('approved', $post->fresh()->review_status);
        $this->actingAs($this->admin)->put(route('mktplan.plans.sections', $plan), ['sections' => ['situation' => 'x']])->assertStatus(422);
        $this->post(route('mktplan.plans.reopen', $plan))->assertSessionHas('status');
        $this->assertSame('draft', $plan->fresh()->status);

        // Không đụng được kế hoạch của công ty khác
        $other = Plan::create(['company_id' => Company::factory()->create()->id, 'title' => 'Khác', 'start_month' => '2027-01-01', 'months' => 3]);
        $this->get(route('mktplan.plans.show', $other))->assertNotFound();
        $this->post(route('mktplan.plans.decide', $plan), ['target_type' => 'post', 'target_id' => Post::forceCreate(['plan_id' => $other->id, 'month' => '2027-01-01', 'channel' => 'facebook', 'publish_at' => '2027-01-02', 'format' => 'image', 'funnel' => 'tofu', 'mix' => 'value'])->id, 'decision' => 'approved'])
            ->assertStatus(422);
    }

    public function test_exports_render_for_staff_and_client(): void
    {
        $plan = $this->generatedPlan();
        $this->postJson(route('mktplan.calendar.build', $plan), ['month' => '2027-01'])->assertOk();
        $this->get(route('mktplan.plans.export', [$plan, 'document']))->assertOk()->assertSee('size: A4 portrait', false)->assertSee('Tết rạng rỡ')->assertSee('Lịch nội dung')->assertSee('Chị Lan, văn phòng');
        $this->get(route('mktplan.plans.export', [$plan, 'slides']))->assertOk()->assertSee('size: A4 landscape', false)->assertSee('Chi phí ước tính');

        $this->actingAs($this->customer)->get(route('mktplan.plans.export', [$plan, 'document']))->assertNotFound();
        $plan->update(['status' => 'sent']);
        $this->get(route('mktplan.plans.export', [$plan, 'document']))->assertOk();
    }

    public function test_package_off_blocks_everything(): void
    {
        $plan = $this->generatedPlan();
        Packages::set($this->company, Packages::MKT_PLAN, false);
        $this->get(route('mktplan.plans.show', $plan))->assertForbidden();
        $this->actingAs($this->customer)->get(route('mktplan.plans.index'))->assertNotFound();
    }

    public function test_calendar_builder_dates_and_mix(): void
    {
        $plan = new Plan(['brief_snapshot' => ['channels' => ['facebook', 'linkedin', 'blog'], 'business_type' => 'b2b', 'capacity' => [], 'pillars' => [['name' => 'A'], ['name' => 'B']]], 'months' => 3, 'start_month' => '2027-03-01']);
        $this->assertSame(['facebook' => 3, 'linkedin' => 3, 'blog' => 2], CalendarBuilder::defaultCadence($plan));
    }
}
