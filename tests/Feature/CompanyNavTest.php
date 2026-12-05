<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use App\Modules\Radar\Models\CompanyModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyNavTest extends TestCase
{
    use RefreshDatabase;

    private function customer(Company $company): User
    {
        $user = User::factory()->create(['role' => Role::User, 'current_company_id' => $company->id]);
        $company->users()->attach($user);

        return $user;
    }

    public function test_dashboard_has_left_nav_with_only_dashboard_when_no_module_is_open(): void
    {
        $company = Company::factory()->create();
        config(['radar.customer_access' => true]);

        $this->actingAs($this->customer($company))->get('/')->assertOk()
            ->assertSee('aria-label="Khu vực công ty"', false)
            ->assertSee('Dashboard')
            ->assertDontSee(route('radar.company.trends'));
    }

    public function test_radar_group_hidden_from_customers_until_opened(): void
    {
        $company = Company::factory()->create();
        CompanyModule::create(['company_id' => $company->id, 'module' => 'radar']);
        config(['radar.customer_access' => false]);

        $this->actingAs($this->customer($company))->get('/')->assertOk()->assertDontSee(route('radar.company.trends'));
    }

    public function test_admin_does_not_see_radar_group_until_module_is_enabled(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->admin()->create(['current_company_id' => $company->id]);

        $this->actingAs($admin)->get('/')->assertOk()->assertDontSee(route('radar.company.trends'));
    }

    public function test_admin_sees_radar_group_once_enabled(): void
    {
        $company = Company::factory()->create();
        CompanyModule::create(['company_id' => $company->id, 'module' => 'radar']);
        $admin = User::factory()->admin()->create(['current_company_id' => $company->id]);

        $this->actingAs($admin)->get('/')->assertOk()->assertSee(route('radar.company.trends'));
    }
}
