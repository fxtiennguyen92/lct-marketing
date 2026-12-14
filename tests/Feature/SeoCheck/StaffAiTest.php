<?php

namespace Tests\Feature\SeoCheck;

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Modules\SeoCheck\Models\SeoCheck;
use App\Modules\SeoCheck\Models\SeoCheckAiCall;
use App\Modules\SeoCheck\Support\AiVisibility;
use App\Modules\SeoCheck\Support\GeminiClient;
use App\Modules\SeoCheck\Support\HostResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class StaffAiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->instance(HostResolver::class, new FakeResolver);
        Http::preventStrayRequests();
    }

    private function staff(): User
    {
        return User::factory()->create(['role' => Role::Manager]);
    }

    private function doneCheck(string $mode = 'site'): SeoCheck
    {
        return SeoCheck::create([
            'uuid' => (string) Str::uuid(), 'url' => 'https://shopabc.vn/', 'url_hash' => 'h', 'host' => 'shopabc.vn', 'mode' => $mode,
            'status' => SeoCheck::DONE, 'score' => 70, 'steps' => ['home'],
            'results' => ['steps' => ['home' => ['checks' => []]], 'meta' => ['pages' => [['url' => 'https://shopabc.vn/', 'title' => 'Shop ABC']], 'title' => 'Shop ABC']],
        ]);
    }

    private function gemini(array $grounded = ['title' => 'shopabc.vn', 'text' => 'Bạn có thể tham khảo Shop ABC ở Cầu Giấy.']): void
    {
        Http::fake(function (Request $request) use ($grounded) {
            $url = $request->url();
            if (str_starts_with($url, 'https://shopabc.vn/')) {
                return Http::response(ArticleBlogFlowTest::goodArticle('Shop ABC – Máy lọc nước Hà Nội'), 200, ['Content-Type' => 'text/html']);
            }
            if (! str_contains($url, 'generativelanguage.googleapis.com')) {
                return Http::response('', 404);
            }
            $this->assertSame('test-key-1234', $request->header('x-goog-api-key')[0] ?? null);
            $body = $request->data();
            $usage = ['promptTokenCount' => 2000, 'candidatesTokenCount' => 500, 'thoughtsTokenCount' => 100];

            if (isset($body['tools'])) {
                return Http::response(['candidates' => [[
                    'content' => ['parts' => [['text' => $grounded['text']]]],
                    'groundingMetadata' => ['webSearchQueries' => ['máy lọc nước hà nội'], 'groundingChunks' => [
                        ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/abc', 'title' => $grounded['title']]],
                        ['web' => ['uri' => 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/def', 'title' => 'doithu.vn']],
                    ]],
                ]], 'usageMetadata' => $usage]);
            }

            $prompt = $body['contents'][0]['parts'][0]['text'];
            $json = str_contains($prompt, 'Đọc trang chủ')
                ? ['brand' => 'Shop ABC', 'aliases' => ['ShopABC'], 'industry' => 'Máy lọc nước', 'area' => 'Hà Nội', 'questions' => ['Mua máy lọc nước RO ở đâu uy tín tại Hà Nội?', 'Máy lọc nước nào tốt cho nước máy?']]
                : ['summary' => 'Trang chủ chưa nói rõ khu vực phục vụ.', 'criteria' => [['name' => 'Nói rõ làm gì, cho ai, ở đâu ngay phần đầu', 'score' => 6, 'comment' => 'Thiếu khu vực.']],
                    'weak_passages' => [['original' => 'Máy RO lọc được gần như mọi tạp chất', 'problem' => 'Chung chung', 'rewrite' => 'Shop ABC lắp máy lọc RO tại [điền: quận phục vụ] trong 24 giờ.']],
                    'missing_questions' => ['Giá lắp đặt bao nhiêu?'], 'additions' => ['Bảng giá tham khảo'],
                    'title_suggestion' => 'Máy lọc nước RO chính hãng tại Hà Nội | Shop ABC', 'meta_description_suggestion' => 'Mô tả mới'];

            return Http::response(['candidates' => [['content' => ['parts' => [['text' => json_encode($json, JSON_UNESCAPED_UNICODE)]]]]], 'usageMetadata' => $usage]);
        });
    }

    public function test_access_is_limited_to_staff_on_marketing_domain(): void
    {
        $check = $this->doneCheck();

        $this->get('/seo-check')->assertRedirect(route('login'));
        $this->actingAs(User::factory()->create(['role' => Role::User]))->get('/seo-check')->assertForbidden();
        $this->actingAs($this->staff())->get('/seo-check')->assertOk()->assertSee('Check SEO');
        $this->get('/seo-check/'.$check->uuid)->assertOk()->assertSee('Gợi ý sửa nội dung bằng AI');
        $this->get('/admin/seo-check')->assertForbidden(); // quản lý không vào được cấu hình
        $this->get('http://check-seo.licortech.com/seo-check/'.$check->uuid)->assertNotFound();
    }

    public function test_admin_saves_key_encrypted_and_budget(): void
    {
        $this->actingAs(User::factory()->admin()->create());
        $this->post('/admin/seo-check', ['api_key' => 'AIzaSecret9876', 'budget' => 3.5])->assertRedirect();

        $this->assertSame('AIzaSecret9876', GeminiClient::apiKey());
        $this->assertSame(3.5, GeminiClient::dailyBudget());
        $this->assertStringNotContainsString('AIzaSecret9876', (string) \DB::table('settings')->where('key', GeminiClient::KEY_SETTING)->value('value'));
        $this->get('/admin/seo-check')->assertOk()->assertSee('••••9876')->assertDontSee('AIzaSecret9876');

        $this->post('/admin/seo-check', ['budget' => 2])->assertRedirect();
        $this->assertSame('AIzaSecret9876', GeminiClient::apiKey()); // để trống thì giữ key cũ
        $this->post('/admin/seo-check', ['budget' => 2, 'remove_key' => 1]);
        $this->assertNull(GeminiClient::apiKey());
    }

    public function test_content_grading_without_key_explains(): void
    {
        $check = $this->doneCheck();
        $this->actingAs($this->staff())->postJson("/seo-check/{$check->uuid}/ai/content/0")
            ->assertStatus(422)->assertJsonFragment(['message' => 'Chưa có API key của Gemini. Quản trị viên nhập ở Quản trị → Check SEO → Cấu hình AI.']);
    }

    public function test_content_grading_stores_suggestions_and_logs_cost(): void
    {
        Setting::put(GeminiClient::KEY_SETTING, 'test-key-1234');
        $this->gemini();
        $check = $this->doneCheck();
        $this->actingAs($this->staff());

        $this->postJson("/seo-check/{$check->uuid}/ai/content/0")->assertOk();
        $this->postJson("/seo-check/{$check->uuid}/ai/content/5")->assertNotFound();

        $result = $check->fresh()->results['ai']['content'][0];
        $this->assertSame('home', $result['kind']);
        $this->assertSame(6, $result['criteria'][0]['score']);
        $this->assertStringContainsString('[điền: quận phục vụ]', $result['weak_passages'][0]['rewrite']);

        $call = SeoCheckAiCall::sole();
        $this->assertSame('content:home', $call->purpose);
        $this->assertSame(600, $call->output_tokens); // tính cả token suy nghĩ
        $this->assertEqualsWithDelta((2000 * 1.5 + 600 * 9) / 1_000_000, $call->cost_usd, 0.00001);

        $this->get("/seo-check/{$check->uuid}")->assertOk()->assertSee('Đoạn nên viết lại')->assertSee('Shop ABC lắp máy lọc RO')->assertSee('Giá lắp đặt bao nhiêu?');

        // Kết quả kỹ thuật không bị ghi đè
        $this->assertArrayHasKey('home', $check->fresh()->results['steps']);
    }

    public function test_daily_budget_blocks_calls(): void
    {
        Setting::put(GeminiClient::KEY_SETTING, 'test-key-1234');
        Setting::put(GeminiClient::BUDGET_SETTING, '0.5');
        SeoCheckAiCall::create(['purpose' => 'x', 'model' => 'm', 'cost_usd' => 0.6]);
        $this->gemini();
        $check = $this->doneCheck();

        $this->actingAs($this->staff())->postJson("/seo-check/{$check->uuid}/ai/content/0")->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'hết ngân sách AI hôm nay'));
    }

    public function test_visibility_questions_edit_and_grounded_answers(): void
    {
        Setting::put(GeminiClient::KEY_SETTING, 'test-key-1234');
        $this->gemini();
        $check = $this->doneCheck();
        $this->actingAs($this->staff());

        $this->post("/seo-check/{$check->uuid}/ai/questions")->assertRedirect();
        $vis = $check->fresh()->results['ai']['visibility'];
        $this->assertSame('Shop ABC', $vis['brand']);
        $this->assertCount(2, $vis['questions']);

        $this->postJson("/seo-check/{$check->uuid}/ai/visibility/0-0")->assertOk();
        $this->postJson("/seo-check/{$check->uuid}/ai/visibility/0-1")->assertOk();
        $this->postJson("/seo-check/{$check->uuid}/ai/visibility/0-3")->assertNotFound(); // mặc định hỏi 3 lần: 0, 1, 2
        $stored = $check->fresh()->results['ai']['visibility']['answers'][0];
        $this->assertCount(2, $stored['runs']);
        $summary = AiVisibility::summarize($stored);
        $this->assertSame(2, $summary['runs']);
        $this->assertSame(2, $summary['cited']);
        $this->assertSame(['shopabc.vn' => 2, 'doithu.vn' => 2], $summary['sources']);
        $answer = $stored['runs'][0];
        $this->assertTrue($answer['cited']);
        $this->assertTrue($answer['mentioned']);
        $this->assertSame(['shopabc.vn', 'doithu.vn'], $answer['sources']);
        $this->assertSame(2, (int) SeoCheckAiCall::where('purpose', 'visibility:ask')->sum('search_queries'));

        // Sửa câu hỏi: lưu bộ mới, xoá câu trả lời cũ
        $this->post("/seo-check/{$check->uuid}/ai/questions", ['questions' => "Câu một?\n\nCâu hai?\nCâu ba?"])->assertRedirect();
        $vis = $check->fresh()->results['ai']['visibility'];
        $this->assertSame(['Câu một?', 'Câu hai?', 'Câu ba?'], $vis['questions']);
        $this->assertSame([], $vis['answers']);
        $this->postJson("/seo-check/{$check->uuid}/ai/visibility/9-0")->assertNotFound();

        $this->get("/seo-check/{$check->uuid}")->assertOk()->assertSee('Câu hai?')->assertSee('Hỏi Gemini (9 lượt)');
    }

    public function test_mention_without_citation(): void
    {
        Setting::put(GeminiClient::KEY_SETTING, 'test-key-1234');
        $this->gemini(['title' => 'baochi.vn', 'text' => 'Một số nơi bán: ShopABC, Điện máy X.']);
        $check = $this->doneCheck();
        $check->update(['results' => $check->results + ['ai' => ['visibility' => ['brand' => 'Shop ABC', 'aliases' => ['ShopABC'], 'questions' => ['Mua ở đâu?'], 'answers' => []]]]]);

        $this->actingAs($this->staff())->postJson("/seo-check/{$check->uuid}/ai/visibility/0-0")->assertOk();
        $answer = $check->fresh()->results['ai']['visibility']['answers'][0]['runs'][0];
        $this->assertFalse($answer['cited']);
        $this->assertTrue($answer['mentioned']);
    }

    public function test_staff_can_run_a_check_from_the_dashboard(): void
    {
        Http::fake(fn () => Http::response('', 404));
        $this->actingAs($this->staff());
        $this->post('/seo-check', ['url' => 'shopabc.vn', 'mode' => 'site'])->assertRedirect();
        $check = SeoCheck::sole();
        $this->assertNotNull($check->user_id);
        $this->postJson("/seo-check/{$check->uuid}/steps/robots")->assertOk();
    }
}
