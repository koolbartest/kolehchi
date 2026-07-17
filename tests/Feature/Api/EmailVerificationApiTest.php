<?php

namespace Tests\Feature\Api;

use App\Models\User;
use App\Notifications\ApiVerifyEmailNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * پوشش رفع اشکال Revision 3 مورد ۵: جریان Email Verification برای کاربران
 * ثبت‌نام‌شده از طریق API. قبلاً هیچ لینک قابل‌استفاده بدون Session وب
 * وجود نداشت (رجوع به REVIEW_FIXES_R3.md مورد ۵ برای تحلیل کامل).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class EmailVerificationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_api_registration_sends_the_api_specific_verification_notification(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/register', [
            'name' => 'Test User',
            'email' => 'apiuser@example.test',
            'phone' => '+16045550100',
            'password' => 'CorrectPass123',
            'password_confirmation' => 'CorrectPass123',
        ])->assertCreated();

        $user = User::where('email', 'apiuser@example.test')->firstOrFail();

        Notification::assertSentTo($user, ApiVerifyEmailNotification::class);
        // فقط دقیقاً یک بار — رفع اشکال Revision 4 مورد ۲.
        Notification::assertSentToTimes($user, ApiVerifyEmailNotification::class, 1);
    }

    /**
     * رفع اشکال Revision 4 مورد ۲ (جداسازی شفاف Flow وب/API): ثبت‌نام از
     * طریق API هرگز نباید Notification *دقیقاً* از کلاس پایه Laravel
     * (`Illuminate\Auth\Notifications\VerifyEmail`) دریافت کند — فقط و
     * فقط نسخه API-محور.
     *
     * نکته فنی مهم (کشف‌شده حین کار روی Revision 4 مورد ۱۲): بعد از
     * فارسی‌سازی ایمیل‌ها، هم App\Notifications\VerifyEmailNotification
     * (وب) و هم App\Notifications\ApiVerifyEmailNotification (API) از
     * همان `VerifyEmail` پایه Extend می‌شوند تا متن مشترک را به ارث ببرند
     * — یعنی هر دو `instanceof VerifyEmail::class` هستند. `assertNotSentTo`
     * با پارامتر دوم به‌تنهایی از instanceof استفاده می‌کند، پس
     * `assertNotSentTo($user, VerifyEmail::class)` به‌اشتباه به‌خاطر خود
     * ApiVerifyEmailNotification هم Fail می‌شد (Positive نادرست). برای
     * تشخیص دقیق «کلاس پایه خام، نه یک زیرکلاس»، از Callback با مقایسه
     * دقیق get_class() استفاده می‌شود — این همان Filter دومی است که
     * `assertNotSentTo`/`assertSentTo` بعد از فیلتر instanceof اعمال
     * می‌کنند.
     */
    public function test_api_registration_never_sends_the_default_web_verification_notification(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/register', [
            'name' => 'Test User',
            'email' => 'apionly@example.test',
            'phone' => '+16045550101',
            'password' => 'CorrectPass123',
            'password_confirmation' => 'CorrectPass123',
        ])->assertCreated();

        $user = User::where('email', 'apionly@example.test')->firstOrFail();

        Notification::assertNotSentTo(
            $user,
            \Illuminate\Auth\Notifications\VerifyEmail::class,
            fn ($notification) => get_class($notification) === \Illuminate\Auth\Notifications\VerifyEmail::class,
        );
    }

    /**
     * لینک تولیدشده باید به Route API (`api.verification.verify`) اشاره
     * کند، نه Route وب (`verification.verify`) که به Session نیاز دارد.
     */
    public function test_generated_verification_link_points_to_the_api_route_not_the_web_route(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $notification = new ApiVerifyEmailNotification();
        $mail = $notification->toMail($user);

        $this->assertStringContainsString('/api/v1/email/verify/', $mail->actionUrl);
        $this->assertStringNotContainsString('/verify-email/', $mail->actionUrl);
    }

    /**
     * تأیید واقعی: کلیک روی لینک API-محور **بدون هیچ Header Authorization**
     * (دقیقاً مثل یک کلیک واقعی از داخل کلاینت ایمیل) باید ایمیل را تأیید
     * کند. این مهم‌ترین تست این بخش است — دقیقاً همان چیزی که در Revision 2
     * شکسته بود.
     */
    public function test_clicking_the_api_verification_link_without_any_auth_header_verifies_the_email(): void
    {
        Event::fake([Verified::class]);

        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $verificationUrl = URL::temporarySignedRoute(
            'api.verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        // عمداً بدون withHeader('Authorization', ...) — این دقیقاً همان
        // چیزی است که این تست باید تضمین کند.
        $response = $this->getJson($verificationUrl);

        $response->assertOk();
        $response->assertJsonPath('success', true);

        $this->assertNotNull($user->fresh()->email_verified_at);
        Event::assertDispatched(Verified::class);
    }

    public function test_api_verification_rejects_invalid_hash(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $verificationUrl = URL::temporarySignedRoute(
            'api.verification.verify',
            now()->addMinutes(60),
            ['id' => $user->id, 'hash' => 'wrong-hash']
        );

        $response = $this->getJson($verificationUrl);

        $response->assertStatus(403);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_api_verification_rejects_tampered_or_expired_signature(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        // امضای منقضی‌شده (زمان در گذشته).
        $verificationUrl = URL::temporarySignedRoute(
            'api.verification.verify',
            now()->subMinutes(5),
            ['id' => $user->id, 'hash' => sha1($user->email)]
        );

        $response = $this->getJson($verificationUrl);

        $response->assertStatus(403);
        $this->assertNull($user->fresh()->email_verified_at);
    }

    public function test_api_resend_uses_the_api_specific_notification(): void
    {
        Notification::fake();

        $user = User::factory()->unverified()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('user');
        $token = $user->createToken('test')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson('/api/v1/email/verification-notification')
            ->assertOk();

        Notification::assertSentTo($user, ApiVerifyEmailNotification::class);
    }
}
