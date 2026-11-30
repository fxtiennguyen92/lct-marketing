<?php

namespace Tests\Feature;

use App\Mail\UserCredentials;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class UserCredentialsTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $extra = []): array
    {
        return $extra + [
            'name' => 'Khách A', 'email' => 'khach@example.com', 'role' => 'user', 'is_active' => 1,
            'companies' => [Company::factory()->create()->id],
        ];
    }

    public function test_create_with_generated_password_and_send_email(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload([
            'password_mode' => 'auto', 'must_change_password' => 1, 'send' => 1,
        ]))->assertRedirect(route('admin.users.index'))->assertSessionHas('status');

        $user = User::where('email', 'khach@example.com')->firstOrFail();
        $this->assertTrue($user->must_change_password);
        $this->assertNotNull($user->credentials_sent_at);

        Mail::assertSent(UserCredentials::class, function (UserCredentials $mail) use ($user) {
            return $mail->hasTo('khach@example.com') && Hash::check($mail->plainPassword, $user->password)
                && str_contains($mail->render(), $mail->plainPassword);
        });
    }

    public function test_create_without_email_shows_generated_password_once(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();

        $res = $this->actingAs($admin)->post(route('admin.users.store'), $this->payload([
            'password_mode' => 'auto', 'must_change_password' => 0, 'send' => 0,
        ]));

        $cred = $res->getSession()->get('credentials');
        $this->assertSame('khach@example.com', $cred['email']);
        $user = User::where('email', 'khach@example.com')->firstOrFail();
        $this->assertTrue(Hash::check($cred['password'], $user->password));
        $this->assertFalse($user->must_change_password);
        Mail::assertNothingSent();
    }

    public function test_manual_password_is_required_when_chosen(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload(['password_mode' => 'manual', 'send' => 0]))
            ->assertSessionHasErrors('password');

        $this->actingAs($admin)->post(route('admin.users.store'), $this->payload([
            'password_mode' => 'manual', 'password' => 'matkhau-rieng-1', 'send' => 0,
        ]))->assertSessionHasNoErrors()->assertSessionMissing('credentials');
        $this->assertTrue(Hash::check('matkhau-rieng-1', User::where('email', 'khach@example.com')->value('password')));
    }

    public function test_resend_only_for_non_admin_who_never_logged_in(): void
    {
        Mail::fake();
        $admin = User::factory()->admin()->create();
        $fresh = User::factory()->create(['last_login_at' => null]);
        $active = User::factory()->create(['last_login_at' => now()]);
        $otherAdmin = User::factory()->admin()->create(['last_login_at' => null]);

        $this->actingAs($admin)->get(route('admin.users.index'))->assertSee(route('admin.users.credentials', $fresh), false)
            ->assertDontSee(route('admin.users.credentials', $active), false)
            ->assertDontSee(route('admin.users.credentials', $otherAdmin), false);

        $old = $fresh->password;
        $this->actingAs($admin)->post(route('admin.users.credentials', $fresh))->assertSessionHas('status');
        $fresh->refresh();
        $this->assertNotSame($old, $fresh->password);
        $this->assertTrue($fresh->must_change_password);
        Mail::assertSent(UserCredentials::class, fn ($m) => $m->resent && $m->hasTo($fresh->email));

        $this->actingAs($admin)->post(route('admin.users.credentials', $active))->assertStatus(422);
        $this->actingAs($admin)->post(route('admin.users.credentials', $otherAdmin))->assertForbidden();
    }

    public function test_user_must_change_password_before_using_app(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create(['password' => 'tam-thoi-123', 'must_change_password' => true]);
        $user->companies()->attach($company);

        $this->post('/login', ['email' => $user->email, 'password' => 'tam-thoi-123']);
        $this->get(route('dashboard'))->assertRedirect(route('password.change'));
        $this->get(route('password.change'))->assertOk()->assertSee('Đặt mật khẩu mới');

        // Không được dùng lại mật khẩu tạm
        $this->put(route('password.change.update'), ['password' => 'tam-thoi-123', 'password_confirmation' => 'tam-thoi-123'])
            ->assertSessionHasErrors('password');

        $this->put(route('password.change.update'), ['password' => 'mat-khau-moi-1', 'password_confirmation' => 'mat-khau-moi-1'])
            ->assertRedirect();
        $this->assertFalse($user->fresh()->must_change_password);
        $this->get(route('dashboard'))->assertOk();
    }
}
