<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\ApiVerifyEmailNotification;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * پوشش Revision 4 مورد ۱۲: فارسی‌سازی ایمیل‌های Verify Email و Reset
 * Password برای هر دو مسیر وب و API. این فایل مستقیماً محتوای واقعی
 * MailMessage تولیدشده توسط toMail() را بررسی می‌کند (Subject، متن خطوط،
 * و URL) — نه فقط این‌که یک Notification «فرستاده شده» است.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md.
 */
class PersianEmailNotificationsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        app()->setLocale('fa');
    }

    // -----------------------------------------------------------------
    // Verify Email — مسیر وب.
    // -----------------------------------------------------------------

    public function test_web_verify_email_notification_has_persian_subject_and_body(): void
    {
        $user = User::factory()->create();

        $mail = (new VerifyEmailNotification())->toMail($user);

        $this->assertSame(__('auth.verify_email_mail_subject'), $mail->subject);
        $this->assertSame(__('auth.verify_email_mail_greeting'), $mail->greeting);
        $this->assertContains(__('auth.verify_email_mail_line1'), $mail->introLines);
        $this->assertSame(__('auth.verify_email_mail_action'), $mail->actionText);
        $this->assertContains(__('auth.verify_email_mail_line2'), $mail->outroLines);
        $this->assertSame(__('auth.verify_email_mail_salutation'), $mail->salutation);
    }

    public function test_web_verify_email_notification_url_points_to_web_verification_route(): void
    {
        $user = User::factory()->create();

        $mail = (new VerifyEmailNotification())->toMail($user);

        $this->assertStringContainsString('/verify-email/', $mail->actionUrl);
        $this->assertStringNotContainsString('/api/', $mail->actionUrl);
    }

    // -----------------------------------------------------------------
    // Verify Email — مسیر API.
    // -----------------------------------------------------------------

    /**
     * ApiVerifyEmailNotification از VerifyEmailNotification (فارسی) Extend
     * می‌شود، پس باید همان متن فارسی را به ارث ببرد — فقط URL متفاوت است.
     */
    public function test_api_verify_email_notification_has_the_same_persian_body_as_web(): void
    {
        $user = User::factory()->create();

        $webMail = (new VerifyEmailNotification())->toMail($user);
        $apiMail = (new ApiVerifyEmailNotification())->toMail($user);

        $this->assertSame($webMail->subject, $apiMail->subject);
        $this->assertSame($webMail->introLines, $apiMail->introLines);
        $this->assertSame($webMail->actionText, $apiMail->actionText);
        $this->assertSame($webMail->outroLines, $apiMail->outroLines);
    }

    public function test_api_verify_email_notification_url_points_to_api_verification_route(): void
    {
        $user = User::factory()->create();

        $mail = (new ApiVerifyEmailNotification())->toMail($user);

        $this->assertStringContainsString('/api/v1/email/verify/', $mail->actionUrl);
    }

    // -----------------------------------------------------------------
    // Reset Password — مسیر مشترک وب/API.
    // -----------------------------------------------------------------

    public function test_reset_password_notification_has_persian_subject_and_body(): void
    {
        $user = User::factory()->create();

        $mail = (new ResetPasswordNotification('fake-token'))->toMail($user);

        $this->assertSame(__('auth.reset_password_mail_subject'), $mail->subject);
        $this->assertSame(__('auth.reset_password_mail_greeting'), $mail->greeting);
        $this->assertContains(__('auth.reset_password_mail_line1'), $mail->introLines);
        $this->assertSame(__('auth.reset_password_mail_action'), $mail->actionText);
        $this->assertContains(__('auth.reset_password_mail_line3'), $mail->outroLines);
        $this->assertSame(__('auth.reset_password_mail_salutation'), $mail->salutation);
    }

    /**
     * خط انقضا (line2) شامل عدد واقعی دقیقه منقضی‌شدن است (پارامتر
     * :count) — این تست تأیید می‌کند مقدار جایگزین‌شده واقعاً در متن
     * نهایی ظاهر می‌شود، نه این‌که Placeholder خام باقی مانده باشد.
     */
    public function test_reset_password_notification_expiry_line_contains_actual_minute_count(): void
    {
        $user = User::factory()->create();

        $mail = (new ResetPasswordNotification('fake-token'))->toMail($user);

        $expectedMinutes = config('auth.passwords.users.expire', 60);
        $expectedLine = __('auth.reset_password_mail_line2', ['count' => $expectedMinutes]);

        $this->assertContains($expectedLine, $mail->outroLines);
        $this->assertStringNotContainsString(':count', implode(' ', $mail->outroLines));
    }

    public function test_reset_password_notification_url_points_to_reset_password_route_with_token_and_email(): void
    {
        $user = User::factory()->create();

        $mail = (new ResetPasswordNotification('a-real-looking-token'))->toMail($user);

        $this->assertStringContainsString('/reset-password/a-real-looking-token', $mail->actionUrl);
        $this->assertStringContainsString('email='.urlencode($user->email), $mail->actionUrl);
    }
}
