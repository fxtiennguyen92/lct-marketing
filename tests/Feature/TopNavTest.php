<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TopNavTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_menu_groups_connections_guide_and_radar_by_role(): void
    {
        $company = Company::factory()->create();

        // Quản trị viên: Nguồn dữ liệu viết tắt + menu Cài đặt có đủ 3 mục
        $admin = User::factory()->admin()->create(['current_company_id' => $company->id]);
        $this->actingAs($admin)->get(route('admin.companies.index'))->assertOk()
            ->assertSee('GA4, GSC, Ads, Meta')->assertSee('Kết nối GSA, Meta')
            ->assertSee(route('guide'))->assertSee(route('radar.admin.overview'));

        // Quản lý: có Hướng dẫn, không có kết nối chung và Radar
        $manager = User::factory()->create(['role' => Role::Manager, 'current_company_id' => $company->id]);
        $this->actingAs($manager)->get(route('admin.companies.index'))->assertOk()
            ->assertSee(route('guide'))->assertDontSee('Kết nối GSA, Meta')->assertDontSee(route('radar.admin.overview'));

        // Khách hàng: không có menu Cài đặt
        $customer = User::factory()->create(['role' => Role::User, 'current_company_id' => $company->id]);
        $company->users()->attach($customer);
        $this->actingAs($customer)->get(route('profile.edit'))->assertOk()
            ->assertDontSee(route('guide'))->assertDontSee('Kết nối GSA, Meta');
    }
}
