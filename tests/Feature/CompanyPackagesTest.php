<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Company;
use App\Models\User;
use App\Support\Packages;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyPackagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_company_page_lists_packages_and_toggles_progress(): void
    {
        $company = Company::factory()->create();
        $manager = User::factory()->create(['role' => Role::Manager]);
        $this->actingAs($manager);

        $this->get(route('admin.companies.edit', $company))->assertOk()
            ->assertSee('Gói đang dùng')->assertSee('Quản lý Web &amp; Fanpage', false)->assertSee('Luôn bật')
            ->assertSee('Quản lý tiến độ')->assertSee('Bật gói')
            ->assertSee('Radar')->assertSee('Sắp ra mắt');

        $this->assertTrue(Packages::enabled($company, Packages::WEB));
        $this->assertFalse(Packages::enabled($company, Packages::PROGRESS));

        $this->post(route('admin.companies.package', [$company, 'progress']))->assertSessionHas('status', fn ($s) => str_contains($s, 'Đã bật'));
        $this->assertTrue(Packages::enabled($company, Packages::PROGRESS));
        $this->post(route('admin.companies.package', [$company, 'progress']))->assertSessionHas('status', fn ($s) => str_contains($s, 'Dữ liệu đã có được giữ lại'));
        $this->assertFalse(Packages::enabled($company, Packages::PROGRESS));

        $this->post(route('admin.companies.package', [$company, 'radar']))->assertStatus(422);
        $this->post(route('admin.companies.package', [$company, 'web']))->assertStatus(422);
        $this->post(route('admin.companies.package', [$company, 'khong-co']))->assertNotFound();
    }

    public function test_customers_cannot_toggle_packages(): void
    {
        $company = Company::factory()->create();
        $this->actingAs(User::factory()->create(['role' => Role::User]))
            ->post(route('admin.companies.package', [$company, 'progress']))->assertForbidden();
    }
}
