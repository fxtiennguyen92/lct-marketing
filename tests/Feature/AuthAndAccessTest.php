<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthAndAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee('Đăng nhập');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
    }

    public function test_user_with_one_company_lands_on_dashboard(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $company = Company::factory()->create();
        $user->companies()->attach($company);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])->assertRedirect(route('dashboard'));
        $this->get('/')->assertOk()->assertSee($company->name);
    }

    public function test_user_with_many_companies_must_choose(): void
    {
        $user = User::factory()->create(['password' => 'secret123']);
        $user->companies()->attach(Company::factory()->count(2)->create());

        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])->assertRedirect(route('companies.select'));
        $this->get('/')->assertRedirect(route('companies.select'));
    }

    public function test_inactive_user_cannot_login(): void
    {
        $user = User::factory()->create(['password' => 'secret123', 'is_active' => false]);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret123'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_user_cannot_switch_to_unassigned_company(): void
    {
        $user = User::factory()->create();
        $user->companies()->attach(Company::factory()->create());
        $other = Company::factory()->create();

        $this->actingAs($user)->post(route('companies.switch', $other))->assertForbidden();
    }

    public function test_regular_user_cannot_open_admin_or_sources(): void
    {
        $user = User::factory()->create();
        $user->companies()->attach(Company::factory()->create());

        $this->actingAs($user)->get(route('admin.companies.index'))->assertForbidden();
        $this->actingAs($user)->get(route('sources.index'))->assertForbidden();
    }

    public function test_staff_sees_all_companies(): void
    {
        $manager = User::factory()->manager()->create();
        Company::factory()->count(3)->create();

        $this->assertSame(3, $manager->accessibleCompanies()->count());
        $this->actingAs($manager)->get(route('admin.companies.index'))->assertOk();
    }

    public function test_manager_cannot_create_admin(): void
    {
        $manager = User::factory()->manager()->create();

        $this->actingAs($manager)->post(route('admin.users.store'), [
            'name' => 'X', 'email' => 'x@example.com', 'password' => 'password123', 'role' => 'admin', 'is_active' => 1,
        ])->assertSessionHasErrors('role');
    }

    public function test_admin_creates_and_edits_company(): void
    {
        $admin = User::factory()->admin()->create();
        $customer = User::factory()->create();

        $this->actingAs($admin)->post(route('admin.companies.store'), [
            'name' => 'Licortech', 'website' => 'https://licortech.vn', 'brand_keywords' => 'licortech, lct', 'is_active' => 1, 'users' => [$customer->id],
        ])->assertRedirect(route('admin.companies.index'))->assertSessionHasNoErrors();

        $company = Company::where('name', 'Licortech')->firstOrFail();
        $this->assertSame(['licortech', 'lct'], $company->brand_keywords);
        $this->assertTrue($company->users->contains($customer));

        $this->actingAs($admin)->get(route('admin.companies.edit', $company))->assertOk();
        $this->actingAs($admin)->put(route('admin.companies.update', $company), [
            'name' => 'Licortech Việt Nam', 'website' => '', 'brand_keywords' => '', 'is_active' => 0,
        ])->assertRedirect(route('admin.companies.index'))->assertSessionHasNoErrors();

        $company->refresh();
        $this->assertSame('Licortech Việt Nam', $company->name);
        $this->assertFalse($company->is_active);
        $this->assertSame([], $company->brand_keywords);
        $this->assertTrue($company->users->isEmpty());
    }
}
