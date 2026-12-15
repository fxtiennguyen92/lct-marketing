<?php

namespace Tests\Feature\MktPlan;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use App\Modules\MktPlan\Models\AdBenchmark;
use App\Modules\MktPlan\Models\Brief;
use App\Modules\MktPlan\Models\Persona;
use App\Modules\MktPlan\Models\RateCard;
use App\Modules\MktPlan\Support\AiSettings;
use App\Modules\MktPlan\Support\Completeness;
use App\Modules\MktPlan\Support\Targeting;
use App\Support\Packages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MktPlanStageOneTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = Company::factory()->create(['website' => 'https://nhakhoa-sen.vn']);
        $this->admin = User::factory()->admin()->create(['current_company_id' => $this->company->id]);
    }

    private function enable(): void
    {
        Packages::set($this->company, Packages::MKT_PLAN, true);
    }

    public function test_package_toggles_from_company_page(): void
    {
        $this->actingAs($this->admin)->get(route('admin.companies.edit', $this->company))->assertOk()->assertSee('Plan Marketing');
        $this->assertFalse(Packages::enabled($this->company, Packages::MKT_PLAN));

        $this->post(route('admin.companies.package', [$this->company, Packages::MKT_PLAN]))->assertSessionHas('status');
        $this->assertTrue(Packages::enabled($this->company, Packages::MKT_PLAN));
    }

    public function test_package_off_hides_module(): void
    {
        $this->actingAs($this->admin)->get(route('mktplan.overview'))->assertForbidden();
        $this->get(route('mktplan.brief.edit'))->assertForbidden();
        $this->get('/')->assertOk()->assertDontSee(route('mktplan.overview'));
    }

    public function test_package_on_shows_nav_for_staff_only(): void
    {
        $this->enable();
        $this->actingAs($this->admin)->get('/')->assertOk()->assertSee(route('mktplan.overview'))->assertSee('Brief &amp; persona', false);
        $this->get(route('mktplan.overview'))->assertOk()->assertSee('Bước 1 · Brief &amp; persona', false)->assertSee('0%');

        $customer = User::factory()->create(['role' => Role::User, 'current_company_id' => $this->company->id]);
        $this->company->users()->attach($customer);
        $this->actingAs($customer)->get('/')->assertOk()->assertDontSee(route('mktplan.overview'));
        $this->get(route('mktplan.overview'))->assertForbidden();
        $this->get(route('mktplan.admin.config'))->assertForbidden();
    }

    public function test_save_brief_and_completeness(): void
    {
        $this->enable();
        $this->actingAs($this->admin)->get(route('mktplan.brief.edit'))->assertOk()->assertSee('https://nhakhoa-sen.vn', false);

        $this->put(route('mktplan.brief.update'), [
            'business_type' => 'b2c',
            'channels' => ['facebook', 'blog', 'tiktok'],
            'website_url' => 'https://nhakhoa-sen.vn',
            'facebook_url' => 'https://facebook.com/nhakhoasen',
            'blog_url' => 'https://nhakhoa-sen.vn/blog',
            'industry' => 'Nha khoa',
            'products' => "Niềng răng\nBọc sứ",
            'usp' => 'Bác sĩ 15 năm kinh nghiệm',
            'region' => 'TP.HCM',
            'primary_cta' => 'book',
            'capacity' => ['writer', 'photo'],
            'voice' => ['formal' => 4, 'expert' => 2, 'playful' => 9, 'pronoun' => 'Chúng tôi – Bạn'],
            'pillars' => [['name' => 'Kiến thức răng miệng', 'description' => ''], ['name' => ''], ['name' => 'Câu chuyện khách hàng'], ['name' => 'Hậu trường']],
        ])->assertSessionHasErrors('channels.2');

        $this->put(route('mktplan.brief.update'), [
            'business_type' => 'b2c',
            'channels' => ['blog', 'facebook'],
            'website_url' => 'https://nhakhoa-sen.vn',
            'facebook_url' => 'https://facebook.com/nhakhoasen',
            'blog_url' => 'https://nhakhoa-sen.vn/blog',
            'industry' => 'Nha khoa',
            'products' => "Niềng răng\nBọc sứ",
            'usp' => 'Bác sĩ 15 năm kinh nghiệm',
            'region' => 'TP.HCM',
            'primary_cta' => 'book',
            'capacity' => ['writer', 'photo'],
            'voice' => ['formal' => 4, 'expert' => 2, 'playful' => 9, 'pronoun' => 'Chúng tôi – Bạn'],
            'pillars' => [['name' => 'Kiến thức răng miệng', 'description' => ''], ['name' => ''], ['name' => 'Câu chuyện khách hàng'], ['name' => 'Hậu trường']],
        ])->assertRedirect(route('mktplan.brief.edit'))->assertSessionHas('status', 'Đã lưu brief.');

        $brief = Brief::where('company_id', $this->company->id)->firstOrFail();
        $this->assertSame(['facebook', 'blog'], $brief->channels, 'Kênh sắp theo thứ tự cố định');
        $this->assertEquals(['formal' => 4, 'expert' => 2, 'pronoun' => 'Chúng tôi – Bạn'], $brief->voice, 'Bỏ giá trị thanh trượt ngoài 1–5');
        $this->assertCount(3, $brief->pillars, 'Bỏ trụ cột không có tên');

        $c = Completeness::of($brief->load('personas'));
        $this->assertFalse($c['ready']);
        $this->assertSame(['Có ít nhất 1 persona'], $c['sections']['personas']['missing']);
        $this->assertSame([], $c['sections']['business']['missing']);
        $this->assertSame([], $c['sections']['content']['missing']);
    }

    public function test_persona_flow_with_targeting_suggestion(): void
    {
        $this->enable();
        Brief::forCompany($this->company)->forceFill(['company_id' => $this->company->id, 'business_type' => 'b2b', 'channels' => ['linkedin']])->save();

        $this->actingAs($this->admin)->get(route('mktplan.personas.create'))->assertOk()
            ->assertSee('Quy mô công ty (nhân sự)')->assertDontSee('Thu nhập/tháng')->assertSee('LinkedIn');

        $this->post(route('mktplan.personas.store'), [
            'name' => 'Anh Minh, Giám đốc vận hành',
            'data' => [
                'industries' => 'Sản xuất',
                'company_size' => ['51–200', 'Trên 1.000', 'khong-hop-le'],
                'job_titles' => 'Giám đốc vận hành',
                'seniority' => ['Giám đốc'],
                'business_problem' => 'Chi phí vận hành cao',
                'buying_cycle' => '1–3 tháng',
                'la' => 'bỏ',
            ],
        ])->assertSessionHas('status');

        $persona = Persona::firstOrFail();
        $this->assertTrue($persona->is_primary, 'Persona đầu tiên là persona chính');
        $this->assertSame(['51–200', 'Trên 1.000'], $persona->data['company_size']);
        $this->assertArrayNotHasKey('la', $persona->data);
        $this->assertSame(['Director', 'VP'], $persona->targeting['linkedin']['seniorities']);
        $this->assertSame(['51–200', '1.001–5.000', '5.001–10.000', 'Trên 10.000'], $persona->targeting['linkedin']['company_sizes']);
        $this->assertSame('Giám đốc vận hành', $persona->targeting['linkedin']['job_titles']);

        $this->assertTrue(Completeness::of($persona->brief->load('personas'))['sections']['personas']['missing'] === []);

        // Persona thứ hai được chọn làm chính → persona cũ thôi là chính
        $this->post(route('mktplan.personas.store'), ['name' => 'Chị Hà, Trưởng phòng mua hàng', 'is_primary' => '1']);
        $this->assertFalse($persona->fresh()->is_primary);

        // Xoá persona chính → persona còn lại thành chính
        $second = Persona::where('name', 'like', 'Chị Hà%')->firstOrFail();
        $this->delete(route('mktplan.personas.destroy', $second))->assertRedirect(route('mktplan.brief.edit'));
        $this->assertTrue($persona->fresh()->is_primary);

        // Tối đa 3 persona
        $this->post(route('mktplan.personas.store'), ['name' => 'P2']);
        $this->post(route('mktplan.personas.store'), ['name' => 'P3']);
        $this->post(route('mktplan.personas.store'), ['name' => 'P4'])->assertStatus(422);
        $this->get(route('mktplan.personas.create'))->assertStatus(422);
    }

    public function test_persona_popup_keeps_brief_page_and_returns_json(): void
    {
        $this->enable();
        $ajax = ['X-Requested-With' => 'XMLHttpRequest'];
        $json = $ajax + ['Accept' => 'application/json'];

        // Brief chưa lưu, đang chọn B2B trên form: popup hỏi câu B2B, không có layout trang
        $this->actingAs($this->admin)->get(route('mktplan.personas.create', ['type' => 'b2b']), $ajax)->assertOk()
            ->assertSee('Quy mô công ty (nhân sự)')->assertSee('savePersona', false)->assertDontSee('<html', false);

        // Lỗi kiểm tra trả JSON 422, không chuyển trang
        $this->post(route('mktplan.personas.store'), ['business_type' => 'b2b', 'name' => ''], $json)
            ->assertStatus(422)->assertJsonValidationErrors('name');

        $res = $this->post(route('mktplan.personas.store'), [
            'business_type' => 'b2b', 'name' => 'Anh Minh', 'data' => ['job_titles' => 'COO'],
        ], $json)->assertOk()->assertJson(['message' => 'Đã thêm persona "Anh Minh".']);
        $this->assertStringContainsString('Anh Minh', $res->json('cards'));
        $this->assertStringContainsString('Độ đầy đủ', $res->json('completeness'));

        $brief = Brief::where('company_id', $this->company->id)->firstOrFail();
        $this->assertSame('b2b', $brief->business_type, 'Persona đầu tiên lưu luôn loại hình đang chọn');

        // Đã có persona: đổi loại hình trên form chưa lưu thì popup vẫn theo loại hình đã lưu và báo
        $this->get(route('mktplan.personas.create', ['type' => 'b2c']), $ajax)->assertOk()
            ->assertSee('Quy mô công ty (nhân sự)')->assertSee('Lưu brief trước');

        $persona = Persona::firstOrFail();
        $this->get(route('mktplan.personas.edit', $persona), $ajax)->assertOk()->assertSee('deletePersona', false);
        $this->put(route('mktplan.personas.update', $persona), ['name' => 'Anh Minh COO'], $json)->assertOk()
            ->assertJson(['message' => 'Đã lưu persona "Anh Minh COO".']);

        $res = $this->delete(route('mktplan.personas.destroy', $persona), [], $json)->assertOk();
        $this->assertStringContainsString('Chưa có persona', $res->json('cards'));
        $this->assertSame(0, Persona::count());

        // Trang Brief: nút mở popup, form có cảnh báo rời trang
        $this->get(route('mktplan.brief.edit'))->assertOk()->assertSee('openPersona', false)->assertSee('data-leave-guard', false)
            ->assertDontSee(route('mktplan.personas.create'), false);
    }

    public function test_cannot_open_other_company_persona(): void
    {
        $this->enable();
        $other = Company::factory()->create();
        $brief = Brief::forCompany($other);
        $brief->company_id = $other->id;
        $brief->save();
        $persona = $brief->personas()->create(['name' => 'Khác']);

        $this->actingAs($this->admin)->get(route('mktplan.personas.edit', $persona))->assertNotFound();
        $this->delete(route('mktplan.personas.destroy', $persona))->assertNotFound();
    }

    public function test_targeting_suggestion_for_b2c(): void
    {
        $t = Targeting::suggest('b2c', ['age_range' => ['25–34', '55+'], 'gender' => ['Nữ'], 'location' => 'TP.HCM']);
        $this->assertSame(['age_min' => 25, 'age_max' => 65, 'genders' => ['Nữ'], 'locations' => 'TP.HCM'], $t['facebook']);
        $this->assertArrayNotHasKey('linkedin', $t);
    }

    public function test_admin_config_saves_models_rates_and_benchmarks(): void
    {
        $this->assertSame(7, RateCard::count(), 'Có sẵn các hạng mục sản xuất');
        $this->assertSame(8, AdBenchmark::count(), '2 kênh × 4 mục tiêu');
        $this->assertSame('gemini-3.1-pro-preview', AiSettings::model('write'));

        $manager = User::factory()->create(['role' => Role::Manager]);
        $this->actingAs($manager)->get(route('mktplan.admin.config'))->assertForbidden();

        $this->actingAs($this->admin)->get(route('mktplan.admin.config'))->assertOk()->assertSee('Chưa có giá')->assertSee('Chưa có key');
        $this->get('/')->assertSee(route('mktplan.admin.config'));

        $this->put(route('mktplan.admin.ai.update'), ['models' => ['write' => 'Gemini Pro!', 'structured' => 'gemini-3.5-flash'], 'budget' => 2])
            ->assertSessionHasErrors('models.write');
        $this->put(route('mktplan.admin.ai.update'), ['models' => ['write' => 'gemini-3.5-flash', 'structured' => 'gemini-3.5-flash'], 'budget' => 1.5])
            ->assertSessionHas('status');
        $this->assertSame('gemini-3.5-flash', AiSettings::model('write'));
        $this->assertSame(1.5, AiSettings::dailyBudget());

        $rate = RateCard::where('code', 'blog_post')->firstOrFail();
        $other = RateCard::where('code', 'fb_image')->firstOrFail();
        $this->put(route('mktplan.admin.rates.update'), ['rates' => [
            $rate->id => ['price_low' => 1500000, 'price_high' => 800000],
            $other->id => ['price_low' => '', 'price_high' => 300000],
        ]])->assertSessionHas('status');
        $this->assertSame([800000, 1500000], [$rate->fresh()->price_low, $rate->fresh()->price_high], 'Nhập ngược thì đổi chỗ');
        $this->assertSame([300000, 300000], [$other->fresh()->price_low, $other->fresh()->price_high], 'Một giá thì dùng cho cả hai');

        $b = AdBenchmark::where('channel', 'facebook')->where('objective', 'leads')->firstOrFail();
        $this->put(route('mktplan.admin.benchmarks.update'), ['benchmarks' => [
            $b->id => ['cpl_low' => 40000, 'cpl_mid' => 80000, 'cpl_high' => 150000, 'ctr' => 1.2, 'source' => 'Số thực tế Q4/2026', 'checked_at' => '2026-12-15'],
        ]])->assertSessionHas('status');
        $b->refresh();
        $this->assertTrue($b->isFilled());
        $this->assertSame(80000, (int) $b->cpl_mid);
        $this->assertSame('2026-12-15', $b->checked_at->format('Y-m-d'));
    }
}
