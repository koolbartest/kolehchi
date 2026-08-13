<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Coverage for the existing user-facing `/dashboard` route
 * (resources/views/dashboard.blade.php, a static Blade view — not a
 * Livewire component — rendered via Route::view() behind the same
 * ['auth', 'verified', 'account.active'] middleware group as every other
 * authenticated-user page). This test does not change the Dashboard UI or
 * add any new behavior; it only documents/locks in what already exists,
 * mirroring the access-control test pattern already established in
 * Tests\Feature\Advertisement\MyAdvertisementsUiTest for the identical
 * middleware group.
 */
class UserDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    // -----------------------------------------------------------------
    // دسترسی
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/dashboard')->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/dashboard')->assertForbidden();
    }

    public function test_authenticated_active_user_can_access_dashboard(): void
    {
        $user = $this->makeUser();

        $this->actingAs($user)->get('/dashboard')->assertOk();
    }

    // -----------------------------------------------------------------
    // محتوای صفحه
    // -----------------------------------------------------------------

    public function test_dashboard_shows_current_users_name_and_active_status(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['name' => 'Dashboard Test User'])->save();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        // نمای فشرده (Partial مشترک با پروفایل) اکنون فقط نام را مستقیم
        // نشان می‌دهد، نه یک عبارت «خوش‌آمدید»، دقیقاً همان الگوی خودِ
        // صفحهٔ پروفایل.
        $response->assertSee('Dashboard Test User');
        $response->assertSee(__('common.status_active'));
    }

    /**
     * قرارداد محصول تأییدشده: خط قبلی «ایمیل تأیید شده: بله» عمداً حذف
     * شده — این مسیر همیشه پشت Middleware «verified» است، پس آن مقدار
     * همیشه «بله» بود و هیچ اطلاعات واقعی اضافه نمی‌کرد. خودِ جریان
     * تأیید ایمیل/Middleware دست‌نخورده مانده (رجوع به
     * test_unverified_user_is_redirected_to_verification_notice بالا)؛
     * فقط این خط نمایشی از UI حذف شده.
     */
    public function test_dashboard_no_longer_shows_the_removed_email_verified_line(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertDontSee(__('common.email_verified_label'));
    }

    public function test_dashboard_shows_mini_hero_stats(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertSee(__('profile.stat_status_label'));
        $response->assertSee(__('profile.stat_ads_label'));
        $response->assertSee(__('profile.stat_joined_label'));
    }

    public function test_dashboard_does_not_leak_another_users_name(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $other->forceFill(['name' => 'Someone Elses Name'])->save();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertDontSee('Someone Elses Name');
    }

    // -----------------------------------------------------------------
    // پیوندهای اقدام سریع — بدون Route نامعتبر
    // -----------------------------------------------------------------

    public function test_all_quick_action_links_resolve_to_valid_routes(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();

        $response->assertSee('href="'.route('advertisements.mine').'"', false);
        $response->assertSee('href="'.route('traveler-verifications.mine').'"', false);
        $response->assertSee('href="'.route('contact-requests.received').'"', false);
        $response->assertSee('href="'.route('contact-requests.sent').'"', false);
        $response->assertSee('href="'.route('interactions.mine').'"', false);
        $response->assertSee('href="'.route('profile.edit').'"', false);
    }

    /**
     * قابلیت‌های تازه‌سطح در بازطراحی این دور — همگی Route های از قبل
     * موجود، فقط قبلاً از داشبورد لینک نمی‌شدند.
     */
    public function test_create_advertisement_and_security_links_are_present(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $response->assertSee('href="'.route('advertisements.create').'"', false);
        $response->assertSee('href="'.route('profile.password').'"', false);
        $response->assertSee('href="'.route('profile.telegram').'"', false);
    }

    public function test_telegram_action_shows_connect_prompt_when_not_linked(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['telegram_user_id' => null])->save();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertSee(__('profile.telegram_connect_button'));
    }

    public function test_telegram_action_shows_manage_prompt_when_linked(): void
    {
        $user = $this->makeUser();
        $user->forceFill(['telegram_user_id' => 123456789])->save();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertSee(__('profile.telegram_manage_action'));
    }
}
