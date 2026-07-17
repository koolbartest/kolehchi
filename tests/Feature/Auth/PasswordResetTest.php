<?php

namespace Tests\Feature\Auth;

use App\Http\Livewire\Auth\ForgotPassword;
use App\Http\Livewire\Auth\ResetPassword;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش AUTH-003: لینک زمان‌دار، عدم افشای وجود/عدم‌وجود ایمیل.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_request_shows_same_message_for_existing_and_nonexistent_email(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $existing = Livewire::test(ForgotPassword::class)
            ->set('email', $user->email)
            ->call('sendResetLink');

        $nonExistent = Livewire::test(ForgotPassword::class)
            ->set('email', 'nobody@example.test')
            ->call('sendResetLink');

        $existing->assertSet('submitted', true);
        $nonExistent->assertSet('submitted', true);

        Notification::assertSentTo($user, ResetPasswordNotification::class);
    }

    public function test_user_can_reset_password_with_valid_token(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        Livewire::test(ResetPassword::class, ['token' => $token, 'email' => $user->email])
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123')
            ->call('resetPassword')
            ->assertHasNoErrors();

        $this->assertTrue(\Hash::check('NewStrongPass123', $user->fresh()->password));
    }

    /**
     * رفع اشکال Revision 3 مورد ۷: Rate Limit درون‌متدی برای ForgotPassword.
     */
    public function test_forgot_password_action_is_rate_limited_independently_of_route_middleware(): void
    {
        Notification::fake();

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(ForgotPassword::class)
                ->set('email', "someone{$i}@example.test")
                ->call('sendResetLink');
        }

        Livewire::test(ForgotPassword::class)
            ->set('email', 'onemoreattempt@example.test')
            ->call('sendResetLink')
            ->assertHasErrors(['rate_limit']);
    }

    /**
     * رفع اشکال Revision 3 مورد ۷: Rate Limit درون‌متدی برای ResetPassword.
     */
    public function test_reset_password_action_is_rate_limited_independently_of_route_middleware(): void
    {
        $user = User::factory()->create();

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(ResetPassword::class, ['token' => 'invalid-token', 'email' => $user->email])
                ->set('password', 'NewStrongPass123')
                ->set('password_confirmation', 'NewStrongPass123')
                ->call('resetPassword');
        }

        Livewire::test(ResetPassword::class, ['token' => 'invalid-token', 'email' => $user->email])
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123')
            ->call('resetPassword')
            ->assertHasErrors(['rate_limit']);
    }

    public function test_reset_fails_with_invalid_token(): void
    {
        $user = User::factory()->create();

        Livewire::test(ResetPassword::class, ['token' => 'invalid-token', 'email' => $user->email])
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123')
            ->call('resetPassword')
            ->assertHasErrors(['email']);
    }

    /**
     * رفع اشکال Revision 4 مورد ۱۰: بعد از Reset موفق از طریق فرم وب، هم
     * Sanctum Tokenهای این کاربر (اگر از API هم استفاده کرده باشد) و هم
     * Sessionهای *دیگر* او در جدول sessions باید پاک شوند. رجوع به
     * App\Models\User::revokeAllTokensAndOtherSessions() برای تحلیل کامل.
     */
    public function test_web_password_reset_revokes_tokens_and_other_sessions(): void
    {
        $user = User::factory()->create();
        $user->createToken('mobile-app');
        $this->assertSame(1, \Laravel\Sanctum\PersonalAccessToken::where('tokenable_id', $user->id)->count());

        \Illuminate\Support\Facades\DB::table('sessions')->insert([
            'id' => 'other-device-session-id',
            'user_id' => $user->id,
            'ip_address' => '203.0.113.5',
            'user_agent' => 'other-device',
            'payload' => base64_encode('irrelevant'),
            'last_activity' => now()->timestamp,
        ]);

        $token = Password::createToken($user);

        Livewire::test(ResetPassword::class, ['token' => $token, 'email' => $user->email])
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123')
            ->call('resetPassword')
            ->assertHasNoErrors();

        $this->assertSame(0, \Laravel\Sanctum\PersonalAccessToken::where('tokenable_id', $user->id)->count());
        $this->assertDatabaseMissing('sessions', ['id' => 'other-device-session-id']);
    }
}
