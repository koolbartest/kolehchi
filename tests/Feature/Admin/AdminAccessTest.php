<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * معیار پایان Phase 1 (IMPLEMENTATION_PHASES.md): «کاربر عادی به مسیرهای
 * Admin دسترسی نداشته باشد». وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_regular_user_cannot_access_admin_dashboard(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_regular_user_cannot_access_admin_users_page(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get(route('admin.users'))->assertForbidden();
    }

    public function test_guest_is_redirected_from_admin_dashboard(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirect(route('login'));
    }

    public function test_moderator_can_access_admin_dashboard(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $this->actingAs($moderator)->get(route('admin.dashboard'))->assertOk();
    }

    public function test_admin_can_access_admin_dashboard(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($admin)->get(route('admin.users'))->assertOk();
    }

    /**
     * Revision 3 مورد ۶: طبق ROLE_PERMISSION_MATRIX.md، Verification Admin
     * فقط «مشاهده محدود» در مدیریت کاربران دارد، نه دسترسی کامل به همان
     * صفحه User Management که Admin/Moderator می‌بینند. در Phase 1 (بدون
     * ماژول Verification واقعی) این یعنی این نقش اصلاً نباید به
     * /admin/users دسترسی داشته باشد، هرچند به Shell کلی /admin (به‌عنوان
     * یک نقش Staff) دسترسی دارد.
     */
    public function test_verification_admin_can_access_admin_shell_but_not_full_user_management(): void
    {
        $verificationAdmin = User::factory()->create();
        $verificationAdmin->assignRole('verification_admin');

        $this->actingAs($verificationAdmin)->get(route('admin.dashboard'))->assertOk();
        $this->actingAs($verificationAdmin)->get(route('admin.users'))->assertForbidden();
    }

    /**
     * Revision 2 — تست جدید صریح طبق درخواست بازبینی: کاربر Staff که
     * suspended/banned شده نباید بتواند وارد پنل مدیریت شود، حتی اگر
     * نقش Staff (مثلاً admin) داشته باشد. account.active اکنون روی گروه
     * Route مربوط به /admin اعمال شده (رفع اشکال Revision 1).
     */
    public function test_suspended_staff_cannot_access_admin_panel(): void
    {
        $admin = User::factory()->suspended()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertForbidden();
    }

    public function test_banned_staff_cannot_access_admin_panel(): void
    {
        $admin = User::factory()->banned()->create();
        $admin->assignRole('admin');

        $this->actingAs($admin)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.users'))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.settings'))->assertForbidden();
    }
}
