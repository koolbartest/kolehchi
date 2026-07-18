<?php

namespace Tests\Feature\Auth;

use App\Http\Livewire\Auth\Register;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use App\Notifications\VerifyEmailNotification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش AUTH-001: ایمیل تکراری رد شود، Password Policy امن، Email Verification
 * ارسال شود، حساب قبل از تأیید ایمیل دسترسی محدود دارد (پوشش‌داده در
 * Feature/Admin/AdminAccessTest و Feature/Profile با middleware verified).
 *
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_user_can_register_with_valid_data(): void
    {
        Notification::fake();

        Livewire::test(Register::class)
            ->set('name', 'Sample User')
            ->set('email', 'sample.user@example.test')
            ->set('phone', '+16045550199')
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123')
            ->call('register')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'sample.user@example.test']);

        $user = User::where('email', 'sample.user@example.test')->first();
        $this->assertTrue($user->hasRole('user'));
        $this->assertNotNull($user->profile);

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
    }

    /**
     * رفع اشکال Revision 4 مورد ۲: بعد از حذف ثبت دستی
     * `Event::listen(Registered::class, ...)` از AppServiceProvider (که
     * در بازبینی Revision 3 نادرست تشخیص داده شد)، این تست صریحاً تضمین
     * می‌کند ثبت‌نام وب دقیقاً یک Notification تأیید ایمیل می‌فرستد —
     * نه صفر (که یعنی رفتار خودکار Laravel واقعاً وجود ندارد و باید
     * دوباره دستی ثبت شود) و نه دو عدد (که یعنی یک منبع تکراری پنهان
     * وجود دارد).
     */
    public function test_web_registration_sends_exactly_one_verification_notification(): void
    {
        Notification::fake();

        Livewire::test(Register::class)
            ->set('name', 'Exactly One User')
            ->set('email', 'exactly-one@example.test')
            ->set('phone', '+16045550188')
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123')
            ->call('register')
            ->assertHasNoErrors();

        $user = User::where('email', 'exactly-one@example.test')->firstOrFail();

        Notification::assertSentToTimes($user, VerifyEmailNotification::class, 1);
        // جداسازی شفاف Flow: ثبت‌نام وب هرگز نباید Notification API-محور را بفرستد.
        Notification::assertNotSentTo($user, \App\Notifications\ApiVerifyEmailNotification::class);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'taken@example.test']);

        Livewire::test(Register::class)
            ->set('name', 'Another User')
            ->set('email', 'taken@example.test')
            ->set('phone', '+16045550111')
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123')
            ->call('register')
            ->assertHasErrors(['email']);
    }

    public function test_weak_password_is_rejected(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Weak Pass User')
            ->set('email', 'weak@example.test')
            ->set('phone', '+16045550111')
            ->set('password', '12345678')
            ->set('password_confirmation', '12345678')
            ->call('register')
            ->assertHasErrors(['password']);
    }

    /**
     * رفع اشکال Revision 3 مورد ۷: Middleware `throttle` سطح Route فقط
     * بارگذاری اول صفحه /register را می‌پوشاند، نه فراخوانی واقعی متد
     * register() که از طریق Endpoint مشترک داخلی Livewire ارسال می‌شود.
     * این تست مستقیماً محدودیت درون‌متدی جدید را آزمایش می‌کند.
     */
    public function test_register_action_is_rate_limited_independently_of_route_middleware(): void
    {
        for ($i = 0; $i < 5; $i++) {
            Livewire::test(Register::class)
                ->set('name', 'User '.$i)
                ->set('email', "ratelimit{$i}@example.test")
                ->set('phone', '+1604555'.str_pad((string) $i, 4, '0', STR_PAD_LEFT))
                ->set('password', 'StrongPass123')
                ->set('password_confirmation', 'StrongPass123')
                ->call('register');
        }

        Livewire::test(Register::class)
            ->set('name', 'One More')
            ->set('email', 'onemoreattempt@example.test')
            ->set('phone', '+16045559999')
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123')
            ->call('register')
            ->assertHasErrors(['rate_limit']);
    }

    public function test_unverified_user_cannot_access_dashboard(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('verification.notice'));
    }
}
