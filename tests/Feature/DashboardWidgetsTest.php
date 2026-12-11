<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Widgets\WidgetRegistry;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoFacebookVideoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_creates_default_layout(): void
    {
        $user = User::factory()->admin()->create();
        $company = Company::factory()->create();

        $this->actingAs($user)->get('/')->assertOk()->assertSee('ga4_traffic');
        $this->assertSame(count(WidgetRegistry::defaultLayout()), $company->dashboard->widgets()->count());
    }

    public function test_widget_without_source_reports_not_connected(): void
    {
        $user = User::factory()->admin()->create();
        $company = Company::factory()->create();
        $this->actingAs($user)->get('/');
        $widget = $company->fresh()->dashboard->widgets()->where('type', 'ga4_traffic')->first();

        $this->getJson(route('widgets.data', $widget))
            ->assertOk()
            ->assertJson(['state' => 'not_connected', 'provider' => 'ga4']);
    }

    public function test_add_move_and_remove_widget(): void
    {
        $user = User::factory()->admin()->create();
        $company = Company::factory()->create();
        $this->actingAs($user)->get('/');

        $res = $this->postJson(route('widgets.store'), ['type' => 'ig_overview'])->assertCreated();
        $id = $res->json('widget.id');
        $this->assertFalse($res->json('source.ready'));

        $this->putJson(route('widgets.layout'), ['items' => [['id' => $id, 'x' => 0, 'y' => 0, 'w' => 6, 'h' => 4]]])->assertNoContent();
        $this->assertDatabaseHas('widgets', ['id' => $id, 'w' => 6, 'h' => 4]);

        $this->deleteJson(route('widgets.destroy', $id))->assertNoContent();
        $this->assertDatabaseMissing('widgets', ['id' => $id]);
    }

    public function test_unknown_widget_type_is_rejected(): void
    {
        $user = User::factory()->admin()->create();
        Company::factory()->create();

        $this->actingAs($user)->postJson(route('widgets.store'), ['type' => 'nope'])->assertUnprocessable();
    }

    public function test_default_seed_creates_only_admin_and_demo_company(): void
    {
        $this->seed();

        $this->assertSame(1, User::count());
        $this->assertTrue(User::first()->role->isStaff());
        $this->assertSame(['Công ty Demo'], Company::pluck('name')->all());

        $this->seed(); // chạy lại không nhân đôi
        $this->assertSame(1, User::count());
        $this->assertSame(1, Company::count());
    }

    public function test_facebook_video_and_audience_widgets(): void
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $admin = User::factory()->admin()->create();
        $demo = Company::where('name', 'Công ty Demo')->first();
        $admin->update(['current_company_id' => $demo->id]);
        $this->actingAs($admin);
        $widget = fn (string $type) => $this->postJson(route('widgets.store'), ['type' => $type])->json('widget.id');

        $views = $this->getJson(route('widgets.data', $widget('fb_views')).'?range=3m')->json('data');
        $labels = array_column($views['summary'], 'label');
        $this->assertContains('Xem video ≥ 3 giây', $labels);
        $this->assertContains('Xem video ≥ 1 phút', $labels);
        $avg = collect($views['summary'])->firstWhere('label', 'Thời gian xem TB')['value'];
        $this->assertGreaterThan(5, $avg);
        $this->assertLessThan(60, $avg);

        $types = $this->getJson(route('widgets.data', $widget('fb_content_types')).'?range=3m')->json('data');
        $this->assertSame('bar', $types['kind']);
        $this->assertNotEmpty($types['categories']);
        // Mỗi cột chia 2 màu: đã theo dõi / chưa theo dõi
        $this->assertSame(['Người đã theo dõi', 'Người chưa theo dõi'], array_column($types['series'], 'name'));
        $this->assertSame('views', $types['series'][0]['stack']);

        // Theo tuần: đường % tính lại từ tổng tuần nên luôn trong [0, 1]
        $split = $this->getJson(route('widgets.data', $widget('fb_audience_split')).'?range=6m&group=week')->json('data');
        $this->assertSame('line', $split['kind']);
        foreach (array_filter($split['series'][2]['data'], fn ($v) => $v !== null) as $v) {
            $this->assertGreaterThan(0, $v);
            $this->assertLessThan(1, $v);
        }
        $shares = array_column($split['summary'], 'value');
        $this->assertEqualsWithDelta(1, $shares[0] + $shares[1], 0.0001);
    }

    public function test_ai_traffic_widget_and_channels_keep_ai(): void
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $admin = User::factory()->admin()->create();
        $demo = Company::where('name', 'Công ty Demo')->first();
        $admin->update(['current_company_id' => $demo->id]);
        $this->actingAs($admin);
        $widget = fn (string $type) => $this->postJson(route('widgets.store'), ['type' => $type])->json('widget.id');

        $ai = $this->getJson(route('widgets.data', $id = $widget('ga4_ai_traffic')).'?range=1m')->json('data');
        $this->assertSame('composite', $ai['kind']);
        [$kpis, $line, $bars] = $ai['parts'];
        $this->assertSame('Phiên từ AI', $kpis['items'][0]['label']);
        $this->assertGreaterThan(0, $kpis['items'][0]['value']);
        $this->assertGreaterThan(0, $kpis['items'][1]['value']);
        $this->assertLessThan(0.1, $kpis['items'][1]['value']);
        $this->assertSame('line', $line['kind']);
        $this->assertSame('ChatGPT', $bars['categories'][0]);
        $this->assertContains('Perplexity', $bars['categories']);

        // Trước khi GA4 có kênh AI: báo trống thay vì vẽ số 0
        $old = $this->getJson(route('widgets.data', $id).'?range=custom&from=2026-01-01&to=2026-01-31')->json('data');
        $this->assertSame('empty', $old['kind']);

        // Kênh AI nhỏ, bị đẩy khỏi top 8 vẫn được giữ trên biểu đồ kênh
        $ga = $demo->dataSources()->where('provider', 'ga4')->first();
        foreach (['Paid Social', 'Display', 'Affiliates'] as $ch) {
            DB::table('metrics_daily')->insert([
                'data_source_id' => $ga->id, 'date' => CarbonImmutable::yesterday()->format('Y-m-d'), 'metric' => 'sessions',
                'dimension' => 'sessionDefaultChannelGroup', 'dimension_value' => $ch, 'dimension_hash' => md5($ch), 'value' => 5000,
            ]);
        }
        $channels = $this->getJson(route('widgets.data', $widget('ga4_channels')).'?range=1m')->json('data.categories');
        $this->assertCount(8, $channels);
        $this->assertSame('AI Assistant', end($channels));
    }

    public function test_ga4_hours_heatmap_shows_conversion_rate_by_weekday_and_slot(): void
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $admin = User::factory()->admin()->create();
        $demo = Company::where('name', 'Công ty Demo')->first();
        $admin->update(['current_company_id' => $demo->id]);
        $this->actingAs($admin);

        $id = $demo->getOrCreateDashboard()->widgets()->where('type', 'ga4_hours')->value('id');
        $this->assertNotNull($id, 'widget có sẵn trong bố cục mặc định');
        $data = $this->getJson(route('widgets.data', $id).'?range=1m')->assertOk()->json('data');
        $this->assertSame('heatmap', $data['kind']);
        $this->assertSame('percent', $data['format']);
        $this->assertSame('Tỷ lệ chuyển đổi', $data['value_label']);
        $this->assertCount(56, $data['data'], '7 ngày × 8 khung giờ');
        $this->assertStringContainsString('Tỷ lệ chuyển đổi cao nhất', $data['note']);
    }

    public function test_cannot_read_widget_of_another_company(): void
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $demo = Company::where('name', 'Công ty Demo')->first();
        $widget = $demo->dashboard->widgets()->first();

        $user = User::factory()->create();
        $user->companies()->attach(Company::factory()->create());

        $this->actingAs($user)->getJson(route('widgets.data', $widget))->assertNotFound();
    }

    /** Mọi loại widget đều trả được dữ liệu với bộ dữ liệu mẫu, cho mọi kiểu so sánh. */
    public function test_every_widget_renders_with_demo_data(): void
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $admin = User::factory()->admin()->create();
        $demo = Company::where('name', 'Công ty Demo')->first();
        $admin->update(['current_company_id' => $demo->id]);
        $this->actingAs($admin);

        foreach (array_keys(WidgetRegistry::all()) as $type) {
            $id = $this->postJson(route('widgets.store'), ['type' => $type])->assertCreated()->json('widget.id');

            foreach (['range=1m&compare=previous', 'range=3m&compare=year&group=week', 'range=7d&compare=none', 'range=1y&group=month', 'range=custom&from=2026-01-01&to=2026-01-31&group=day'] as $q) {
                $res = $this->getJson(route('widgets.data', $id).'?'.$q)->assertOk();
                $this->assertSame('ok', $res->json('state'), "{$type} ({$q})");
                $this->assertNotNull($res->json('data.kind'), "{$type} ({$q}) thiếu kind");
            }

            $kind = $this->getJson(route('widgets.data', $id))->json('data.kind');
            $this->assertNotSame('empty', $kind, "{$type} không có dữ liệu với bộ mẫu 28 ngày");
        }
    }

    public function test_annotations_crud(): void
    {
        $user = User::factory()->admin()->create();
        Company::factory()->create();
        $this->actingAs($user);

        $id = $this->postJson(route('annotations.store'), ['date' => '2026-11-01', 'label' => 'Ra mắt'])->assertCreated()->json('id');
        $this->getJson(route('annotations.index'))->assertJsonFragment(['label' => 'Ra mắt']);
        $this->deleteJson(route('annotations.destroy', $id))->assertNoContent();
    }

    public function test_week_and_month_grouping_buckets_line_charts(): void
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $admin = User::factory()->admin()->create();
        $demo = Company::where('name', 'Công ty Demo')->first();
        $admin->update(['current_company_id' => $demo->id]);
        $widget = $demo->dashboard->widgets()->where('type', 'ga4_traffic')->first();
        $this->actingAs($admin);

        $daily = $this->getJson(route('widgets.data', $widget).'?range=6m&group=day')->json('data');
        $weekly = $this->getJson(route('widgets.data', $widget).'?range=6m&group=week')->json('data');
        $monthly = $this->getJson(route('widgets.data', $widget).'?range=6m&group=month')->json('data');

        $this->assertSame('week', $weekly['granularity']);
        $this->assertLessThanOrEqual(28, count($weekly['x']));
        $this->assertLessThanOrEqual(7, count($monthly['x']));
        // Tổng phiên không đổi khi gom nhóm (trừ nhóm đầu thiếu ngày bị bỏ khỏi biểu đồ)
        $this->assertLessThanOrEqual(array_sum($daily['series'][0]['data']), array_sum($weekly['series'][0]['data']));
        $this->assertGreaterThan(array_sum($daily['series'][0]['data']) * 0.85, array_sum($weekly['series'][0]['data']));
        $this->assertGreaterThan(array_sum($daily['series'][0]['data']) * 0.8, array_sum($monthly['series'][0]['data']));
        $this->assertSame($daily['summary'][0]['value'], $weekly['summary'][0]['value']);
        // Nhãn tuần là thứ Hai
        $this->assertSame(1, CarbonImmutable::parse($weekly['x'][0])->dayOfWeekIso);
    }

    public function test_palette_is_saved_for_customers_only(): void
    {
        $customer = User::factory()->create();
        $customer->companies()->attach(Company::factory()->create());
        $admin = User::factory()->admin()->create();

        $this->actingAs($customer)->postJson(route('preferences.palette'), ['palette' => 'e'])->assertJson(['saved' => true]);
        $this->assertSame('e', $customer->fresh()->palette);
        $this->actingAs($customer)->get('/')->assertSee('data-palette="e"', false);

        $this->actingAs($admin)->postJson(route('preferences.palette'), ['palette' => 'c'])->assertJson(['saved' => false]);
        $this->assertNull($admin->fresh()->palette);

        $this->actingAs($customer)->postJson(route('preferences.palette'), ['palette' => 'g'])->assertJson(['saved' => true]);
        $this->actingAs($customer)->get('/')->assertSee('data-palette="g"', false);

        $this->actingAs($customer)->postJson(route('preferences.palette'), ['palette' => 'z'])->assertUnprocessable();

        // Admin: server luôn trả bảng mặc định Mist blue, lựa chọn riêng đọc từ localStorage
        $this->actingAs($admin)->get('/')->assertSee('data-palette="h" data-palette-local', false);
        $this->actingAs($customer)->get('/')->assertSee('data-palette="g">', false);

        // Bảng màu đã bỏ (Graphite và Cobalt, Ink và Vermilion): không chọn được nữa, tài khoản còn lưu thì về mặc định
        $this->actingAs($customer)->postJson(route('preferences.palette'), ['palette' => 'a'])->assertUnprocessable();
        $this->actingAs($customer)->postJson(route('preferences.palette'), ['palette' => 'i'])->assertJson(['saved' => true]);
        $this->actingAs($customer)->get('/')->assertSee('data-palette="i"', false);
        $customer->forceFill(['palette' => 'b'])->save();
        $this->actingAs($customer)->get('/')->assertSee('data-palette="h"', false);
    }

    public function test_guide_is_for_staff_only(): void
    {
        $customer = User::factory()->create();
        $customer->companies()->attach(Company::factory()->create());

        $this->actingAs($customer)->get(route('guide'))->assertForbidden();
        $this->actingAs(User::factory()->manager()->create())->get(route('guide'))->assertOk()->assertSee('Google Analytics 4');
    }

    public function test_every_widget_has_detail_tables_and_excel_export(): void
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $admin = User::factory()->admin()->create();
        $demo = Company::where('name', 'Công ty Demo')->first();
        $admin->update(['current_company_id' => $demo->id]);
        $this->actingAs($admin);

        foreach (array_keys(WidgetRegistry::all()) as $type) {
            $id = $this->postJson(route('widgets.store'), ['type' => $type])->assertCreated()->json('widget.id');

            $this->get(route('widgets.show', $id).'?range=1m')->assertOk()->assertSee('widgetDetail', false);

            foreach (['range=1m', 'range=6m&group=week', 'range=1y&group=month'] as $q) {
                $res = $this->getJson(route('widgets.detail', $id).'?'.$q)->assertOk();
                $this->assertSame('ok', $res->json('state'), "{$type} ({$q})");
                // Trang chi tiết luôn có biểu đồ, kể cả widget dạng bảng/danh sách trên dashboard
                $this->assertContains($res->json('data.kind'), ['line', 'bar', 'heatmap', 'kpis', 'composite'], "{$type} ({$q}) không có biểu đồ");
                $tables = $res->json('tables');
                $this->assertNotEmpty($tables, "{$type} ({$q}) không có bảng");
                foreach ($tables as $t) {
                    $this->assertNotEmpty($t['columns'], "{$type}: bảng {$t['title']} không có cột");
                    $keys = array_column($t['columns'], 'key');
                    foreach (array_slice($t['rows'], 0, 3) as $row) {
                        foreach ($keys as $k) {
                            $this->assertArrayHasKey($k, $row, "{$type}: dòng thiếu cột {$k}");
                        }
                    }
                }
            }

            $download = $this->get(route('widgets.export', $id).'?range=1m')->assertOk();
            $this->assertStringContainsString('spreadsheetml', $download->headers->get('Content-Type'));
            $this->assertStringContainsString('.xlsx', (string) $download->headers->get('Content-Disposition'));
            $this->assertSame('PK', substr(file_get_contents($download->getFile()->getPathname()), 0, 2), "{$type}: file không phải xlsx");
            // Chỉ có dữ liệu: không có dòng thông tin/thương hiệu ở đầu sheet
            $zip = new \ZipArchive;
            $zip->open($download->getFile()->getPathname());
            $strings = (string) $zip->getFromName('xl/sharedStrings.xml').(string) $zip->getFromName('xl/worksheets/sheet1.xml');
            $zip->close();
            $this->assertStringNotContainsString('LicorMarketing', $strings, "{$type}: file Excel còn dòng thông tin");
        }
    }

    public function test_weekly_detail_recomputes_rates_instead_of_summing(): void
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $admin = User::factory()->admin()->create();
        $demo = Company::where('name', 'Công ty Demo')->first();
        $admin->update(['current_company_id' => $demo->id]);
        $widget = $demo->dashboard->widgets()->where('type', 'ga4_traffic')->first();

        $table = $this->actingAs($admin)->getJson(route('widgets.detail', $widget).'?range=3m&group=week')->json('tables.0');

        $this->assertSame('week', $table['granularity']);
        foreach ($table['rows'] as $row) {
            $this->assertEqualsWithDelta($row['engaged'] / $row['sessions'], $row['engagement_rate'], 1e-9);
            $this->assertLessThan(1, $row['engagement_rate']);
        }
    }
}
