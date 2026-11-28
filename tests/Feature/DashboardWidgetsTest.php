<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Widgets\WidgetRegistry;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardWidgetsTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_creates_default_layout(): void
    {
        $user = User::factory()->admin()->create();
        $company = Company::factory()->create();

        $this->actingAs($user)->get('/')->assertOk()->assertSee('Lưu lượng truy cập');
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

    public function test_cannot_read_widget_of_another_company(): void
    {
        $this->seed(DemoSeeder::class);
        $demo = Company::where('slug', 'cong-ty-demo')->first();
        $widget = $demo->dashboard->widgets()->first();

        $user = User::factory()->create();
        $user->companies()->attach(Company::factory()->create());

        $this->actingAs($user)->getJson(route('widgets.data', $widget))->assertNotFound();
    }

    /** Mọi loại widget đều trả được dữ liệu với bộ dữ liệu mẫu, cho mọi kiểu so sánh. */
    public function test_every_widget_renders_with_demo_data(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::where('email', 'admin@example.com')->first();
        $demo = Company::where('slug', 'cong-ty-demo')->first();
        $admin->update(['current_company_id' => $demo->id]);
        $this->actingAs($admin);

        foreach (array_keys(WidgetRegistry::all()) as $type) {
            $id = $this->postJson(route('widgets.store'), ['type' => $type])->assertCreated()->json('widget.id');

            foreach (['range=28d&compare=previous', 'range=90d&compare=year', 'range=7d&compare=none', 'range=custom&from=2026-01-01&to=2026-01-31'] as $q) {
                $res = $this->getJson(route('widgets.data', $id).'?'.$q)->assertOk();
                $this->assertSame('ok', $res->json('state'), "{$type} ({$q})");
                $this->assertNotNull($res->json('data.kind'), "{$type} ({$q}) thiếu kind");
            }

            $kind = $this->getJson(route('widgets.data', $id))->json('data.kind');
            $this->assertNotSame('empty', $kind, "{$type} không có dữ liệu với bộ mẫu 28 ngày");
        }
    }

    public function test_report_page_renders(): void
    {
        $this->seed(DemoSeeder::class);
        $admin = User::where('email', 'admin@example.com')->first();
        $admin->update(['current_company_id' => Company::where('slug', 'cong-ty-demo')->value('id')]);

        $this->actingAs($admin)->get(route('report', ['print' => 1]))->assertOk()->assertSee('Báo cáo marketing');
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
}
