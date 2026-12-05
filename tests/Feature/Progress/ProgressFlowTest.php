<?php

namespace Tests\Feature\Progress;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use App\Modules\Progress\Models\ProgressMapping;
use App\Modules\Progress\Models\ProgressSheet;
use App\Modules\Progress\Models\ProgressSource;
use App\Modules\Progress\Models\ProgressTask;
use App\Support\Packages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProgressFlowTest extends TestCase
{
    use RefreshDatabase;

    private const Q2 = '2ZyXwVuTsRqPoNmLkJiHgFeDcBa9876543210zyxw';

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        $this->configureServiceAccount();
        $this->company = Company::factory()->create();
        $this->admin = User::factory()->admin()->create(['current_company_id' => $this->company->id]);
        Packages::set($this->company, Packages::PROGRESS, true);
    }

    private function fakeSheets(): void
    {
        FakeSheet::fake([
            'Timeline T12' => FakeSheet::newTemplate(),
            'Timeline T11' => FakeSheet::newTemplate(),
            'TIMELINE cũ' => FakeSheet::oldTemplate(),
        ], more: [self::Q2 => ['title' => 'Tiến độ quý 2', 'sheets' => ['Timeline Q2' => FakeSheet::oldTemplate()]]]);
    }

    private function url(string $id = FakeSheet::ID): string
    {
        return "https://docs.google.com/spreadsheets/d/{$id}/edit#gid=0";
    }

    /** Lưu cách chọn cột như trình duyệt gửi (AJAX). */
    private function saveMap(ProgressMapping $m, array $map)
    {
        return $this->putJson(route('progress.setup.mappings.update', $m), ['map' => array_map(fn ($v) => $v === null ? '' : (string) $v, $map)]);
    }

    /** Xác nhận mọi mẫu cột; mẫu cũ chọn Start/Deadline/KPIs là thực tế. */
    private function confirmAll(ProgressSource $source): void
    {
        foreach ($source->mappings()->get() as $m) {
            $map = $m->mapping;
            if ($map['plan_start'] === null && $map['actual_start'] === null) {
                [$map['actual_start'], $map['actual_end'], $map['actual_kpi']] = [4, 5, 6];
            }
            $this->saveMap($m, $map)->assertOk()->assertJson(['ok' => true]);
        }
    }

    public function test_check_lists_only_timeline_space_sheets(): void
    {
        $this->fakeSheets();
        $this->actingAs($this->admin)->post(route('progress.setup.check'), ['url' => $this->url()])
            ->assertRedirect(route('progress.setup.index', ['file' => ProgressSource::first()->id]))
            ->assertSessionHas('status', fn ($s) => str_contains($s, '3 sheet Timeline') && str_contains($s, 'Timelines nháp'));

        $this->assertSame(['Timeline T12', 'Timeline T11', 'TIMELINE cũ'], ProgressSheet::orderBy('id')->pluck('title')->all());
        $this->assertSame(2, ProgressMapping::count(), 'hai sheet cùng tiêu đề dùng chung một mẫu cột');

        $this->get(route('progress.setup.index'))->assertOk()
            ->assertSee('role="tablist"', false)->assertSee('Dùng chung cách chọn cột với: Timeline T11')
            ->assertSee('Dự kiến Start')->assertSee('ngày 100%')->assertSee('Chỉ có 1 cột')
            ->assertDontSee('<label class="label">% KPIs</label>', false);
    }

    public function test_ajax_save_keeps_choices_on_error_and_allows_same_column_twice(): void
    {
        $this->fakeSheets();
        $this->actingAs($this->admin)->post(route('progress.setup.check'), ['url' => $this->url()]);
        $m = ProgressMapping::whereJsonContains('labels', 'Dự kiến Start')->firstOrFail();

        $bad = $m->mapping;
        $bad['task'] = null;
        $bad['priority'] = 99;
        $this->saveMap($m, $bad)->assertStatus(422)->assertJsonPath('errors.priority', 'Cột không hợp lệ.');
        $this->assertFalse($m->fresh()->confirmed);

        $same = $m->mapping;
        $same['plan_end'] = $same['plan_start']; // một cột cho nhiều trường
        $this->saveMap($m, $same)->assertOk()->assertJsonPath('message', 'Đã lưu (áp dụng cho 2 sheet cùng tiêu đề).');
        $this->assertSame($same['plan_start'], $m->fresh()->mapping['plan_end']);
        $this->assertTrue($m->fresh()->confirmed);
    }

    public function test_excluded_sheet_tab_is_locked(): void
    {
        $this->fakeSheets();
        $this->actingAs($this->admin)->post(route('progress.setup.check'), ['url' => $this->url()]);
        $old = ProgressSheet::where('title', 'TIMELINE cũ')->firstOrFail();
        $this->post(route('progress.setup.sheets.toggle', $old));

        $html = $this->get(route('progress.setup.index'))->assertOk()->getContent();
        $this->assertMatchesRegularExpression('/cursor-not-allowed[^>]*title="Sheet đang để &quot;Bỏ qua&quot;[^"]*"[^>]*>\s*<i class="ti ti-lock[^>]*><\/i> TIMELINE cũ/u', $html);
    }

    public function test_import_per_file_keeps_other_files_and_report_is_correct(): void
    {
        $this->fakeSheets();
        $this->actingAs($this->admin)->post(route('progress.setup.check'), ['url' => $this->url()]);
        $q1 = ProgressSource::firstOrFail();

        $this->post(route('progress.setup.import', $q1))->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã nhập 0 task') && str_contains($s, 'chưa được xác nhận'));
        $this->confirmAll($q1);

        $this->get(route('progress.setup.sheets.preview', ProgressSheet::where('title', 'Timeline T12')->first()))->assertOk()
            ->assertSee('I. CHIẾN DỊCH NOEL')->assertSee('Tiêu đề lặp')->assertSee('không phải ngày');

        $this->post(route('progress.setup.import', $q1))->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã nhập 9 task từ 3 sheet'));

        // File thứ hai (quý 2): nhập chỉ thêm dữ liệu của file đó
        $this->post(route('progress.setup.check'), ['url' => $this->url(self::Q2)]);
        $q2 = ProgressSource::where('spreadsheet_id', self::Q2)->firstOrFail();
        $this->assertSame(2, ProgressSource::count());
        $this->confirmAll($q2);
        $this->post(route('progress.setup.import', $q2))->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã nhập 1 task'));
        $this->assertSame(10, ProgressTask::count());

        // Kiểm tra lại / nhập lại file quý 1 không đụng file quý 2
        $this->post(route('progress.setup.check'), ['url' => $this->url()]);
        $this->post(route('progress.setup.import', $q1));
        $this->assertSame(1, ProgressTask::where('source_id', $q2->id)->count());
        $this->assertSame(9, ProgressTask::where('source_id', $q1->id)->count());

        $zalo = ProgressTask::where('source_id', $q1->id)->where('channel', 'Zalo')->firstOrFail();
        $this->assertSame(['2026-10-01', null, 'done'], [$zalo->actual_start->toDateString(), $zalo->completion_percent, $zalo->status]);
        $fb = ProgressTask::where('sheet_title', 'Timeline T12')->where('stt', '1')->firstOrFail();
        $this->assertSame([2, 2, 80.0, 'done', 'I. CHIẾN DỊCH NOEL'], [$fb->start_delay_days, $fb->end_delay_days, $fb->completion_percent, $fb->status, $fb->group_name]);

        // Báo cáo, tất cả thời gian (hôm nay 15/12/2026), chỉ file quý 1 → xoá tạm file quý 2 ở bước sau
        $res = $this->get(route('progress.report', ['from' => '', 'to' => '']))->assertOk();
        $summary = $res->viewData('summary');
        // Hoàn thành chậm chỉ xét task đã bắt đầu: "Video Tết" chưa thực hiện nên chỉ là Bắt đầu chậm
        $this->assertSame([10, 4, 2, 4, 2, 2.0], [$summary['total'], $summary['done'], $summary['in_progress'], $summary['start_late'], $summary['end_late'], $summary['avg_end_delay']]);
        $this->assertSame(65.0, $summary['avg_completion']);
        $this->assertSame([2, 0], [$res->viewData('channels')['TikTok']['start_late'], $res->viewData('channels')['TikTok']['end_late']]);

        // Mặc định 1 tháng (15/11 → 15/12): chỉ 4 task của T11/T12 giao với khoảng này
        $default = $this->get(route('progress.report'))->assertOk();
        $this->assertSame(4, $default->viewData('summary')['total']);
        $this->assertSame(['2026-11-15', '2026-12-15'], [$default->viewData('range')['from'], $default->viewData('range')['to']]);
        // Khoảng tuỳ chọn + kênh
        $this->assertSame(2, $this->get(route('progress.report', ['from' => '2026-10-25', 'to' => '2026-11-30', 'channel' => 'TikTok']))->viewData('summary')['total']);

        // Trang chi tiết: mới nhất trước, nhãn trễ cạnh trạng thái
        $tasks = $this->get(route('progress.tasks', ['from' => '', 'to' => '', 'status' => 'end_late']))->assertOk()
            ->assertSee('Hoàn thành trễ 2 ngày')->assertDontSee('Video Tết')->assertDontSee('Bài SEO');
        $this->assertSame(2, $tasks->viewData('list')->total());
        $this->get(route('progress.tasks', ['from' => '', 'to' => '', 'status' => 'start_late']))->assertOk()
            ->assertSee('Video Tết')->assertSee('Quá ngày bắt đầu 44 ngày')->assertDontSee('Quá ngày hoàn thành');
        $all = $this->get(route('progress.tasks', ['from' => '', 'to' => '']))->viewData('list');
        $this->assertSame('Bài SEO', $all->first()->task, 'task có ngày gần nhất đứng đầu');

        // Cập nhật dữ liệu: đọc lại mọi file, không nhân đôi task
        $this->post(route('progress.refresh'))->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã cập nhật'));
        $this->assertSame(10, ProgressTask::where('company_id', $this->company->id)->count());

        // Xoá một file chỉ xoá dữ liệu của file đó
        $this->delete(route('progress.setup.destroy', $q2));
        $this->assertSame(9, ProgressTask::count());
    }

    public function test_business_and_work_group_report_filters_and_detail_table(): void
    {
        FakeSheet::fake(['Timeline T12' => FakeSheet::currentTemplate()]);
        $this->actingAs($this->admin)->post(route('progress.setup.check'), ['url' => $this->url()]);
        $source = ProgressSource::firstOrFail();
        $this->confirmAll($source);
        $this->post(route('progress.setup.import', $source))->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã nhập 4 task'));
        $this->assertSame(['Content' => 3, 'Quảng cáo' => 1], ProgressTask::selectRaw('work_group, count(*) c')->groupBy('work_group')->pluck('c', 'work_group')->map(fn ($c) => (int) $c)->all());

        $all = ['from' => '', 'to' => ''];
        $res = $this->get(route('progress.report', $all))->assertOk()
            ->assertSee('Tỉ lệ nhóm việc')->assertSee('Theo nghiệp vụ')->assertSee('Chưa thực hiện')->assertSee('Hoàn tất');
        $this->assertSame([['Content', 3, 75.0], ['Quảng cáo', 1, 25.0]], array_map(fn ($g) => [$g['value'], $g['count'], $g['pct']], $res->viewData('workGroups')));
        $this->assertSame(2, $res->viewData('businesses')['Sáng tạo nội dung']['total']);
        // Bấm dòng nghiệp vụ → trang chi tiết lọc theo nghiệp vụ đó
        $res->assertSee(e(route('progress.tasks', $all + ['business' => 'Sáng tạo nội dung'])), false);

        // Lọc theo nghiệp vụ ở trang tổng quan
        $this->assertSame(1, $this->get(route('progress.report', $all + ['business' => 'SEO']))->viewData('summary')['total']);

        // Trang chi tiết: cột mới, lọc nhóm việc + nghiệp vụ, nền nhóm Thực tế
        $this->get(route('progress.tasks', $all + ['work_group' => 'Content', 'business' => 'Sáng tạo nội dung']))->assertOk()
            ->assertSee('Nhóm việc')->assertSee('Nghiệp vụ')->assertSee('Hoàn thành KPIs')->assertSee('Viết 8 bài')->assertSee('Thiết kế 8 ảnh')
            ->assertDontSee('Bài SEO Tết')->assertSee('bg-surface-2 text-ink">Thực tế', false);
        $this->assertSame(1, $this->get(route('progress.tasks', $all + ['work_group' => 'Quảng cáo']))->viewData('list')->total());
    }

    public function test_package_off_hides_everything(): void
    {
        Packages::set($this->company, Packages::PROGRESS, false);
        $this->actingAs($this->admin)->get(route('progress.setup.index'))->assertForbidden();
        $this->actingAs($this->admin)->get(route('progress.report'))->assertForbidden();
        $this->actingAs($this->admin)->get('/')->assertOk()->assertDontSee(route('progress.report'))->assertDontSee(route('progress.setup.index'));
    }

    public function test_package_on_shows_nav_and_customers_can_view(): void
    {
        $customer = User::factory()->create(['role' => Role::User, 'current_company_id' => $this->company->id]);
        $this->company->users()->attach($customer);

        $this->actingAs($customer)->get(route('progress.report'))->assertOk()->assertSee('Không có task nào');
        $this->actingAs($customer)->get(route('progress.setup.index'))->assertForbidden();

        ProgressSource::create(['company_id' => $this->company->id, 'url' => $this->url(), 'spreadsheet_id' => FakeSheet::ID]);
        $this->actingAs($customer)->get(route('progress.report'))->assertOk()->assertSee('Xem chi tiết dữ liệu')
            ->assertDontSee('Cập nhật dữ liệu')->assertDontSee('Cấu hình nguồn');
        $this->actingAs($customer)->post(route('progress.refresh'))->assertForbidden();
        $this->actingAs($customer)->get('/')->assertOk()->assertSee(route('progress.report'))->assertSee('Tiến độ thực hiện');
    }

    public function test_cannot_touch_other_company_files(): void
    {
        $other = ProgressSource::create(['company_id' => Company::factory()->create()->id, 'url' => $this->url(), 'spreadsheet_id' => FakeSheet::ID]);
        $this->actingAs($this->admin)->post(route('progress.setup.import', $other))->assertNotFound();
        $this->actingAs($this->admin)->delete(route('progress.setup.destroy', $other))->assertNotFound();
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
