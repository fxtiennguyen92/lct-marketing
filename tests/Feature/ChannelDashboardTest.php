<?php

namespace Tests\Feature;

use App\Enums\Channel;
use App\Models\Company;
use App\Models\User;
use App\Widgets\WidgetRegistry;
use Database\Seeders\DemoFacebookVideoSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChannelDashboardTest extends TestCase
{
    use RefreshDatabase;

    private function demo(): array
    {
        $this->seed([DemoSeeder::class, DemoFacebookVideoSeeder::class]);
        $admin = User::factory()->admin()->create();
        $demo = Company::where('name', 'Công ty Demo')->first();
        $admin->update(['current_company_id' => $demo->id]);

        return [$admin, $demo];
    }

    public function test_left_nav_lists_only_connected_channels(): void
    {
        $admin = User::factory()->admin()->create();
        $company = Company::factory()->create();
        $admin->update(['current_company_id' => $company->id]);

        $this->actingAs($admin)->get('/')->assertOk()->assertDontSee(route('dashboard.channel', 'web'));
        $this->get(route('dashboard.channel', 'web'))->assertNotFound();

        $company->dataSources()->create(['provider' => 'gsc', 'external_id' => 'sc-domain:x.vn', 'status' => 'connected']);
        $this->get('/')->assertOk()
            ->assertSee(route('dashboard.channel', 'web'))
            ->assertSee('Google Web')
            ->assertDontSee(route('dashboard.channel', 'facebook'));
    }

    public function test_channel_dashboard_has_own_layout_with_only_channel_widgets(): void
    {
        [$admin, $demo] = $this->demo();

        $this->actingAs($admin)->get(route('dashboard.channel', 'facebook'))->assertOk()->assertSee('fb_views');
        $dash = $demo->dashboards()->where('channel', 'facebook')->first();
        $types = $dash->widgets()->pluck('type')->all();
        $this->assertSame(array_column(WidgetRegistry::channelLayout(Channel::Facebook), 'type'), $types);
        $this->assertNotContains('ga4_traffic', $types);

        // Bố cục kênh lấp kín 12 cột mỗi hàng
        foreach (WidgetRegistry::channelLayout(Channel::Web) as $item) {
            $this->assertLessThanOrEqual(12, $item['x'] + $item['w']);
        }

        // Thêm widget / lưu bố cục / khôi phục trên dashboard kênh không đụng tới dashboard tổng
        $overviewCount = $demo->dashboard->widgets()->count();
        $id = $this->postJson(route('widgets.store', ['channel' => 'facebook']), ['type' => 'anomalies'])->assertCreated()->json('widget.id');
        $this->assertDatabaseHas('widgets', ['id' => $id, 'dashboard_id' => $dash->id]);
        $this->assertSame($overviewCount, $demo->dashboard->widgets()->count());

        $overviewWidget = $demo->dashboard->widgets()->first();
        $this->putJson(route('widgets.layout', ['channel' => 'facebook']), ['items' => [['id' => $overviewWidget->id, 'x' => 3, 'y' => 99, 'w' => 3, 'h' => 3]]])->assertNoContent();
        $this->assertNotSame(99, $overviewWidget->fresh()->y);

        $this->post(route('widgets.reset', ['channel' => 'facebook']))->assertRedirect(route('dashboard.channel', 'facebook'));
        $this->assertDatabaseMissing('widgets', ['id' => $id]);

        // Danh mục "Thêm widget" chỉ có widget tổng quan và của kênh
        $catalog = WidgetRegistry::catalog(Channel::Facebook);
        $this->assertSame(['Tổng quan', 'Facebook'], array_keys($catalog));
    }

    public function test_kpi_overview_is_grouped_by_source_and_filtered_on_channel(): void
    {
        [$admin, $demo] = $this->demo();
        $this->actingAs($admin)->get('/');

        $kpi = $demo->dashboard->widgets()->where('type', 'kpi_overview')->first();
        $data = $this->getJson(route('widgets.data', $kpi).'?range=1m')->assertOk()->json('data');
        $this->assertSame(['ga4', 'gsc', 'google_ads', 'facebook', 'instagram'], array_column($data['groups'], 'source'));
        $this->assertSame('Google Analytics 4', $data['groups'][0]['label']);

        $this->get(route('dashboard.channel', 'web'))->assertOk();
        $webKpi = $demo->dashboards()->where('channel', 'web')->first()->widgets()->where('type', 'kpi_overview')->first();
        $web = $this->getJson(route('widgets.data', $webKpi).'?range=1m')->json('data');
        $this->assertSame(['ga4', 'gsc'], array_column($web['groups'], 'source'));
        $this->assertSame(['ga4', 'gsc'], array_values(array_unique(array_column($web['items'], 'source'))));

        // Trang chi tiết quay về đúng dashboard kênh
        $this->get(route('widgets.show', $webKpi))->assertOk()->assertSee(route('dashboard.channel', 'web'))->assertSee('Dashboard Google Web');
    }
}
