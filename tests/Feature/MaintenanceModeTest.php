<?php

namespace Tests\Feature;

use App\Http\Livewire\Auth\Login;
use App\Http\Livewire\Auth\Register;
use App\Http\Livewire\Profile\ChangePassword;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Revision 3 مورد ۴ — پوشش عملیاتی‌بودن واقعی Setting «maintenance_mode»
 * از طریق App\Http\Middleware\CheckMaintenanceMode.
 *
 * Revision 4 مورد ۳ — پوشش رفع Bypass عمومی `/livewire/update`: تست‌های
 * زیر مستقیماً یک Action واقعی Livewire را (نه فقط بارگذاری صفحه) در
 * زمان Maintenance فرا می‌خوانند تا اثبات کنند تریت
 * `App\Http\Livewire\Concerns\BlocksDuringMaintenance` واقعاً جلوی
 * اکشن‌های Register/Profile/Settings/Admin را می‌گیرد، حتی وقتی
 * Component *قبل از* روشن‌شدن Maintenance mount شده باشد (سناریوی
 * دقیق حفرهٔ Revision 3).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md.
 */
class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->seed(SettingsSeeder::class);
    }

    public function test_regular_user_sees_maintenance_page_when_enabled(): void
    {
        Setting::set('maintenance_mode', true);

        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertStatus(503);
        $response->assertSee(__('common.maintenance_title'));
    }

    public function test_guest_sees_maintenance_page_when_enabled(): void
    {
        Setting::set('maintenance_mode', true);

        $response = $this->get('/dashboard');

        $response->assertStatus(503);
    }

    public function test_owner_bypasses_maintenance_mode(): void
    {
        Setting::set('maintenance_mode', true);

        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $response = $this->actingAs($owner)->get('/admin');

        $response->assertStatus(200);
    }

    public function test_super_admin_bypasses_maintenance_mode(): void
    {
        Setting::set('maintenance_mode', true);

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $response = $this->actingAs($superAdmin)->get('/admin');

        $response->assertStatus(200);
    }

    /**
     * Admin (نه Owner/Super Admin) طبق تصمیم مستندشده در
     * CheckMaintenanceMode باید همچنان صفحه Maintenance ببیند — استثنا
     * فقط برای دو نقش بالای سلسله‌مراتب است.
     */
    public function test_plain_admin_role_does_not_bypass_maintenance_mode(): void
    {
        Setting::set('maintenance_mode', true);

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertStatus(503);
    }

    public function test_login_route_remains_accessible_during_maintenance(): void
    {
        Setting::set('maintenance_mode', true);

        $response = $this->get(route('login'));

        $response->assertStatus(200);
    }

    /**
     * Phase 13B (owner-approved) — the first public *content* route ever
     * added to EXEMPT_ROUTE_NAMES. This exemption only ever covers the
     * read-only page load; the write action on this same page
     * (Show::requestContact()) is independently still blocked during
     * maintenance — see tests/Feature/ContactRequest/ContactRequestUiTest.php::test_request_contact_is_blocked_during_maintenance_mode.
     */
    public function test_advertisement_show_route_remains_accessible_during_maintenance(): void
    {
        Setting::set('maintenance_mode', true);
        $advertisement = \App\Models\Advertisement::factory()->published()->create();

        $response = $this->get(route('advertisements.show', $advertisement));

        $response->assertStatus(200);
    }

    public function test_api_returns_uniform_503_envelope_during_maintenance(): void
    {
        Setting::set('maintenance_mode', true);

        $user = User::factory()->create();
        $user->assignRole('user');
        $token = $user->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/me');

        $response->assertStatus(503);
        $response->assertJsonPath('success', false);
        $response->assertJsonPath('error.code', 'MAINTENANCE_MODE');
    }

    public function test_site_works_normally_when_maintenance_mode_is_disabled(): void
    {
        Setting::set('maintenance_mode', false);

        $user = User::factory()->create();
        $user->assignRole('user');

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertStatus(200);
    }

    /**
     * سناریوی دقیق حفرهٔ Revision 3: کاربر صفحهٔ ثبت‌نام را وقتی
     * Maintenance خاموش است باز می‌کند (Component mount می‌شود)، سپس
     * Maintenance روشن می‌شود، سپس کاربر روی «ثبت‌نام» کلیک می‌کند —
     * یعنی همان درخواست POST به `/livewire/update` که در Revision 3
     * به‌طور کامل Bypass می‌شد. اکنون باید با ۵۰۳ متوقف شود.
     */
    public function test_register_action_is_blocked_during_maintenance_even_if_page_was_loaded_before(): void
    {
        Setting::set('maintenance_mode', false);

        $component = Livewire::test(Register::class)
            ->set('name', 'Sample User')
            ->set('email', 'sample.user@example.test')
            ->set('phone', '+16045550199')
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123');

        Setting::set('maintenance_mode', true);

        $component->call('register')->assertStatus(503);
    }

    /**
     * همان سناریو برای یک Action در پنل Profile (کاربر واردشده) — پوشش
     * صریح مورد «Profile» در متن بازبینی.
     */
    public function test_change_password_action_is_blocked_during_maintenance(): void
    {
        Setting::set('maintenance_mode', false);

        $this->seed(RoleSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('user');

        $livewireComponent = Livewire::actingAs($user)->test(ChangePassword::class)
            ->set('current_password', 'irrelevant')
            ->set('password', 'NewStrongPass123')
            ->set('password_confirmation', 'NewStrongPass123');

        Setting::set('maintenance_mode', true);

        $livewireComponent->call('update')->assertStatus(503);
    }

    /**
     * اثبات این‌که Login عمداً از تریت BlocksDuringMaintenance مستثناست:
     * حتی وقتی Maintenance از قبل روشن است، اکشن `login` باید کار کند
     * (در غیر این صورت هیچ Staff نمی‌تواند برای خاموش‌کردن Maintenance
     * وارد شود).
     */
    public function test_login_action_still_works_during_maintenance(): void
    {
        $this->seed(RoleSeeder::class);
        $user = User::factory()->create(['password' => bcrypt('CorrectPass123')]);
        $user->assignRole('owner');

        Setting::set('maintenance_mode', true);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'CorrectPass123')
            ->call('login')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }
}
