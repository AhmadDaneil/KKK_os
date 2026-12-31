<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AdminResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AdminPasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_request_a_password_reset_link(): void
    {
        Notification::fake();
        $admin = $this->admin();

        $this->post(route('admin.password.email'), ['email' => $admin->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertSentTo($admin, AdminResetPassword::class, function (AdminResetPassword $notification) use ($admin): bool {
            $message = $notification->toMail($admin);

            return $message->mailer === 'customer-reminders'
                && $message->from[0] === config('customer_reminders.from_address')
                && str_contains($message->actionUrl, '/admin/reset-password/')
                && str_contains($message->actionUrl, urlencode($admin->email));
        });
        $this->assertDatabaseHas('staff_audit_logs', [
            'event_type' => 'ADMIN_PASSWORD_RESET_LINK_SENT',
            'target_user_id' => $admin->id,
        ]);
    }

    public function test_reset_requests_do_not_create_tokens_when_mail_is_only_logged(): void
    {
        Notification::fake();
        config(['mail.admin_password_reset_mailer' => 'log']);
        $admin = $this->admin();

        $this->post(route('admin.password.email'), ['email' => $admin->email])
            ->assertRedirect()
            ->assertSessionHasErrors('email');

        Notification::assertNothingSent();
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $admin->email]);
    }

    public function test_reset_email_uses_the_configured_transport_and_contains_the_reset_link(): void
    {
        config([
            'mail.admin_password_reset_mailer' => 'customer-reminders',
            'mail.mailers.customer-reminders.transport' => 'gmail-api',
            'mail.mailers.customer-reminders.client_id' => 'test-client',
            'mail.mailers.customer-reminders.client_secret' => 'test-secret',
            'mail.mailers.customer-reminders.refresh_token' => 'test-refresh',
        ]);
        Http::preventStrayRequests();
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'test-access', 'expires_in' => 3600]),
            'gmail.googleapis.com/gmail/v1/users/me/messages/send' => Http::response(['id' => 'test-message']),
        ]);
        $admin = $this->admin();

        $this->post(route('admin.password.email'), ['email' => $admin->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        Http::assertSent(function ($request) use ($admin): bool {
            if (! str_contains($request->url(), 'gmail.googleapis.com/gmail/v1/users/me/messages/send')) {
                return false;
            }

            $raw = base64_decode(strtr($request['raw'], '-_', '+/'));
            $message = quoted_printable_decode($raw);

            return str_contains($message, $admin->email)
                && str_contains($message, '/admin/reset-password/');
        });
        $this->assertDatabaseHas('staff_audit_logs', [
            'event_type' => 'ADMIN_PASSWORD_RESET_LINK_SENT',
            'target_user_id' => $admin->id,
        ]);
    }

    public function test_inactive_admin_cannot_request_a_reset_link(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'is_active' => false]);

        $this->post(route('admin.password.email'), ['email' => $admin->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertNothingSent();
    }

    public function test_password_reset_link_is_not_sent_to_non_admin_account(): void
    {
        Notification::fake();
        $staff = User::factory()->create([
            'role' => User::ROLE_DESIGNER,
            'is_active' => true,
        ]);

        $this->post(route('admin.password.email'), ['email' => $staff->email])
            ->assertRedirect()
            ->assertSessionHas('status');

        Notification::assertNothingSent();
    }

    public function test_admin_can_reset_their_password_using_a_valid_token(): void
    {
        $admin = $this->admin();
        $token = Password::broker('users')->createToken($admin);

        $this->post(route('admin.password.update'), [
            'token' => $token,
            'email' => $admin->email,
            'password' => 'Admin8!x',
            'password_confirmation' => 'Admin8!x',
        ])->assertRedirect(route('admin.login'))
            ->assertSessionHas('status', 'The admin password has been reset. Please log in.');

        $this->assertTrue(Hash::check('Admin8!x', $admin->fresh()->password));
        $this->assertDatabaseHas('staff_audit_logs', [
            'event_type' => 'ADMIN_PASSWORD_RESET',
            'target_user_id' => $admin->id,
        ]);
    }

    public function test_non_admin_cannot_use_an_admin_password_reset_token(): void
    {
        $staff = User::factory()->create([
            'role' => User::ROLE_DESIGNER,
            'is_active' => true,
        ]);
        $token = Password::broker('users')->createToken($staff);
        $originalPassword = $staff->password;

        $this->from(route('admin.password.reset', ['token' => $token, 'email' => $staff->email]))
            ->post(route('admin.password.update'), [
                'token' => $token,
                'email' => $staff->email,
                'password' => 'NewStaffPassword123!',
                'password_confirmation' => 'NewStaffPassword123!',
            ])->assertRedirect(route('admin.password.reset', ['token' => $token, 'email' => $staff->email]))
            ->assertSessionHasErrors('email');

        $this->assertSame($originalPassword, $staff->fresh()->password);
    }

    private function admin(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_ADMIN,
            'is_active' => true,
        ]);
    }
}
