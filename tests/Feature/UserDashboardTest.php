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
        $response->assertSee(__('common.welcome', ['name' => 'Dashboard Test User']));
        $response->assertSee(__('common.status_active'));
    }

    public function test_dashboard_shows_email_verified_yes_for_a_verified_user(): void
    {
        // نکته: چون خودِ Middleware «verified» قبل از رسیدن به این صفحه
        // اجرا می‌شود، مسیر «کاربر احرازشده اما ایمیل تأیید‌نشده» عملاً
        // هرگز در عمل رخ نمی‌دهد — این تست فقط رفتار واقعاً قابل‌دسترس را
        // مستند می‌کند، نه یک حالت غیرقابل‌دسترس را.
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertSee(__('common.dashboard_account_heading'));
        $response->assertSee(__('common.email_verified_label'));
        $response->assertSee(__('common.yes'));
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
        $response->assertSee(__('common.dashboard_quick_actions_heading'));

        $response->assertSee('href="'.route('advertisements.mine').'"', false);
        $response->assertSee('href="'.route('traveler-verifications.mine').'"', false);
        $response->assertSee('href="'.route('contact-requests.received').'"', false);
        $response->assertSee('href="'.route('contact-requests.sent').'"', false);
        $response->assertSee('href="'.route('interactions.mine').'"', false);
        $response->assertSee('href="'.route('profile.edit').'"', false);
    }
}
