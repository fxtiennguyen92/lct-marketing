<?php

namespace Tests\Feature\Progress;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use App\Modules\Progress\Models\ProgressMapping;
use App\Modules\Progress\Models\ProgressSheet;
use App\Modules\Progress\Models\ProgressSource;
use App\Modules\Progress\Models\ProgressTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProgressFlowTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->configureServiceAccount();
        $this->company = Company::factory()->create();
        $this->admin = User::factory()->admin()->create(['current_company_id' => $this->company->id]);
    }

    private function fakeSheets(): void
    {
        FakeSheet::fake([
            'Timeline T12' => FakeSheet::newTemplate(),
            'Timeline T11' => FakeSheet::newTemplate(),
            'TIMELINE cũ' => FakeSheet::oldTemplate(),
        ]);
    }

    private function url(): string
    {
        return 'https://docs.google.com/spreadsheets/d/'.FakeSheet::ID.'/edit#gid=0';
    }

    public function test_check_lists_timeline_sheets_and_groups_identical_headers(): void
    {
        $this->fakeSheets();
        $this->actingAs($this->admin)->post(route('progress.setup.check'), ['url' => $this->url()])
            ->assertRedirect()->assertSessionHas('status', fn ($s) => str_contains($s, '3 sheet Timeline') && str_contains($s, 'Tổng hợp'));

        $source = ProgressSource::firstOrFail();
        $this->assertSame('Tiến độ marketing', $source->title);
        $this->assertSame(['Timeline T12', 'Timeline T11', 'TIMELINE cũ'], ProgressSheet::orderBy('id')->pluck('title')->all());
        $this->assertSame(2, ProgressMapping::count(), 'hai sheet cùng tiêu đề dùng chung một mẫu cột');
        $this->assertSame('A3', ProgressSheet::where('title', 'Timeline T12')->first()->headerCell());
        $this->assertSame('B2', ProgressSheet::where('title', 'TIMELINE cũ')->first()->headerCell());

        $this->get(route('progress.setup.index'))->assertOk()
            ->assertSee('Mẫu cột A')->assertSee('Mẫu cột B')->assertSee('Chưa lưu')
            ->assertSee('Dự kiến Start')->assertSee('ngày 100%')
            ->assertSee('Chỉ có 1 cột');
    }

    public function test_only_confirmed_mappings_are_imported_and_report_is_correct(): void
    {
        $this->fakeSheets();
        $this->actingAs($this->admin)->post(route('progress.setup.check'), ['url' => $this->url()]);
        $new = ProgressMapping::whereJsonContains('labels', 'Dự kiến Start')->firstOrFail();
        $old = ProgressMapping::whereKeyNot($new->id)->firstOrFail();

        // Chưa xác nhận → không nhập gì
        $this->post(route('progress.setup.import'))->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã nhập 0 task') && str_contains($s, 'chưa được xác nhận'));
        $this->assertSame(0, ProgressTask::count());

        // Xác nhận mẫu mới như hệ thống đoán; mẫu cũ: chọn tay cột Start/Deadline/KPIs là THỰC TẾ
        $this->put(route('progress.setup.mappings.update', $new), ['map' => $new->mapping, 'then' => 'stay'])->assertSessionHasNoErrors();
        $map = $old->mapping;
        $map['actual_start'] = 4;
        $map['actual_end'] = 5;
        $map['actual_kpi'] = 6;
        $this->put(route('progress.setup.mappings.update', $old), ['map' => $map, 'then' => 'preview'])
            ->assertRedirect(route('progress.setup.sheets.preview', ProgressSheet::where('title', 'TIMELINE cũ')->first()));

        $this->get(route('progress.setup.sheets.preview', ProgressSheet::where('title', 'Timeline T12')->first()))->assertOk()
            ->assertSee('I. CHIẾN DỊCH NOEL')->assertSee('Tiêu đề lặp')->assertSee('không phải ngày');

        $this->post(route('progress.setup.import'))->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã nhập 9 task từ 3 sheet'));
        $this->assertSame(9, ProgressTask::count());

        $zalo = ProgressTask::where('channel', 'Zalo')->firstOrFail();
        $this->assertNull($zalo->plan_start);
        $this->assertSame('2026-10-01', $zalo->actual_start->toDateString());
        $this->assertSame([100.0, 'done'], [$zalo->completion_percent, $zalo->status]);

        $fb = ProgressTask::where('sheet_title', 'Timeline T12')->where('stt', '1')->firstOrFail();
        $this->assertSame([2, 2, 80.0, 'done', 'I. CHIẾN DỊCH NOEL'], [$fb->start_delay_days, $fb->end_delay_days, $fb->completion_percent, $fb->status, $fb->group_name]);

        // Báo cáo (hôm nay 15/12/2026)
        $res = $this->get(route('progress.report'))->assertOk();
        $summary = $res->viewData('summary');
        // Mỗi sheet mẫu mới: task1 xong (trễ BĐ, trễ HT), task2 đang làm (deadline 20/12 chưa tới),
        // task3 chưa BĐ và đã quá hạn (BĐ chậm, HT chậm), task4 chưa tới hạn. Mẫu cũ: 1 task xong đúng hạn.
        $this->assertSame(9, $summary['total']);
        $this->assertSame(3, $summary['done']);
        $this->assertSame(2, $summary['in_progress']);
        $this->assertSame(4, $summary['start_late']);
        $this->assertSame(4, $summary['end_late']);
        $this->assertSame(2.0, $summary['avg_end_delay']);
        $channels = $res->viewData('channels');
        $this->assertSame(4, $channels['Facebook']['total']);
        $this->assertSame(2, $channels['TikTok']['end_late']);
        $res->assertSee('Theo kênh')->assertSee('Video Tết');

        $this->get(route('progress.report', ['late' => 'end']))->assertOk()->assertSee('Video Tết')->assertDontSee('Bài SEO');
    }

    public function test_left_nav_shows_progress_only_when_connected_and_customers_can_view(): void
    {
        $customer = User::factory()->create(['role' => Role::User, 'current_company_id' => $this->company->id]);
        $this->company->users()->attach($customer);

        $this->actingAs($customer)->get(route('progress.report'))->assertNotFound();
        $this->actingAs($customer)->get(route('progress.setup.index'))->assertForbidden();

        ProgressSource::create(['company_id' => $this->company->id, 'url' => $this->url(), 'spreadsheet_id' => FakeSheet::ID]);
        $this->actingAs($customer)->get('/')->assertOk()->assertSee(route('progress.report'))->assertSee('Tiến độ thực hiện');
        $this->actingAs($customer)->get(route('progress.report'))->assertOk()->assertSee('Chưa có task nào');
    }

    public function test_friendly_errors(): void
    {
        $this->actingAs($this->admin)->post(route('progress.setup.check'), ['url' => 'https://example.com/abc'])
            ->assertSessionHasErrors(['url' => 'Link không phải link Google Sheet (cần dạng https://docs.google.com/spreadsheets/d/…).']);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 't']),
            'sheets.googleapis.com/*' => Http::response(['error' => ['message' => 'The caller does not have permission']], 403),
        ]);
        $this->post(route('progress.setup.check'), ['url' => $this->url()])
            ->assertSessionHasErrors(['url' => 'Chưa có quyền đọc file. Chia sẻ file cho lct-dashboard@lct-test.iam.gserviceaccount.com (quyền Người xem), hoặc đặt chia sẻ "Bất kỳ ai có đường liên kết".']);
    }
}
