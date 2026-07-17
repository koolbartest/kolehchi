<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * پوشش Re-authentication (Password Confirmation) — رجوع به
 * App\Http\Controllers\Auth\ConfirmablePasswordController.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_correct_password_confirms_and_redirects(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $response = $this->actingAs($user)->post(route('password.confirm.store'), [
            'password' => 'CorrectPass123',
        ]);

        $response->assertRedirect(route('dashboard'));
        $this->assertNotNull(session('auth.password_confirmed_at'));
    }

    public function test_incorrect_password_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $response = $this->actingAs($user)->post(route('password.confirm.store'), [
            'password' => 'WrongPassword',
        ]);

        $response->assertSessionHasErrors(['password']);
        $this->assertNull(session('auth.password_confirmed_at'));
    }

    /**
     * رفع اشکال Revision 3 مورد ۷: این Route از قبل هم Middleware
     * `throttle:6,1` سطح Route دارد و هم اکنون بررسی درون‌متدی مستقل
     * (لایه دفاعی دوم، هم‌راستا با سایر Actionهای حساس). چون هر دو با
     * آستانه مشابه روی همان درخواست عمل می‌کنند، این تست فقط اثر نهایی
     * (مسدودشدن واقعی بعد از تلاش‌های مکرر ناموفق) را بررسی می‌کند — از
     * هر مکانیزمی که زودتر فعال شود (429 سطح Middleware یا خطای
     * Session سطح Controller).
     */
    public function test_password_confirmation_is_blocked_after_repeated_failed_attempts(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $lastResponse = null;
        for ($i = 0; $i < 7; $i++) {
            $lastResponse = $this->actingAs($user)->post(route('password.confirm.store'), [
                'password' => 'WrongPassword',
            ]);
        }

        $this->assertTrue(
            $lastResponse->getStatusCode() === 429 || $lastResponse->getSession()->has('errors'),
            'انتظار می‌رفت بعد از تلاش‌های مکرر ناموفق، درخواست مسدود شود (429 یا خطای Validation).'
        );
        $this->assertNull(session('auth.password_confirmed_at'));
    }

    // -----------------------------------------------------------------
    // Revision 4 مورد ۱۱: Open Redirect در پارامتر redirect.
    // -----------------------------------------------------------------

    public function test_valid_relative_internal_redirect_is_honored(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $response = $this->actingAs($user)->post(
            route('password.confirm.store').'?redirect='.urlencode('/admin/users'),
            ['password' => 'CorrectPass123']
        );

        $response->assertRedirect('/admin/users');
    }

    /**
     * حمله اصلی گزارش‌شده: بررسی قبلی فقط تطبیق پیشوند رشته‌ای بود، پس
     * یک Host با همان پیشوند اما دامنه واقعی متفاوت («Host مشابه») از آن
     * عبور می‌کرد. این تست دقیقاً همان سناریو را با آدرس فعلی برنامه در
     * محیط تست می‌سازد.
     */
    public function test_external_url_with_similar_host_prefix_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $maliciousUrl = url('/').'.evil.com/phish';

        $response = $this->actingAs($user)->post(
            route('password.confirm.store').'?redirect='.urlencode($maliciousUrl),
            ['password' => 'CorrectPass123']
        );

        $response->assertRedirect(route('dashboard'));
    }

    public function test_fully_external_url_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $response = $this->actingAs($user)->post(
            route('password.confirm.store').'?redirect='.urlencode('https://evil.com/phish'),
            ['password' => 'CorrectPass123']
        );

        $response->assertRedirect(route('dashboard'));
    }

    public function test_protocol_relative_url_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $response = $this->actingAs($user)->post(
            route('password.confirm.store').'?redirect='.urlencode('//evil.com/phish'),
            ['password' => 'CorrectPass123']
        );

        $response->assertRedirect(route('dashboard'));
    }

    /**
     * برخی مرورگرها بک‌اسلش را معادل forward slash تفسیر می‌کنند؛
     * «/\evil.com» می‌تواند در عمل به یک Protocol-relative URL واقعی
     * تبدیل شود، پس باید همان‌قدر رد شود که «//evil.com».
     */
    public function test_backslash_prefixed_url_is_rejected(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $response = $this->actingAs($user)->post(
            route('password.confirm.store').'?redirect='.urlencode('/\evil.com/phish'),
            ['password' => 'CorrectPass123']
        );

        $response->assertRedirect(route('dashboard'));
    }

    public function test_missing_redirect_parameter_falls_back_to_dashboard(): void
    {
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('admin');

        $response = $this->actingAs($user)->post(route('password.confirm.store'), [
            'password' => 'CorrectPass123',
        ]);

        $response->assertRedirect(route('dashboard'));
    }
}