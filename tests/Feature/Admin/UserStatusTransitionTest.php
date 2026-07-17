<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\UserManagement;
use App\Models\User;
use App\Policies\UserPolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش Revision 4 مورد ۵ (Status Transition واقعی Ban/Suspend/Reactivate)
 * و مورد ۶ (Permission واقعی Moderator: suspend-users). رجوع به
 * REVIEW_FIXES_R4.md موارد ۵ و ۶ برای تحلیل کامل هر قاعده.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md.
 */
class UserStatusTransitionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // ---------------------------------------------------------------
    // مورد ۵ / بند ۱: Suspend روی کاربر banned ممنوع است.
    // ---------------------------------------------------------------

    public function test_suspend_is_forbidden_on_an_already_banned_user(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create(['status' => User::STATUS_BANNED]);
        $target->assignRole('user');

        $this->assertFalse((new UserPolicy)->suspend($admin, $target));
    }

    public function test_suspend_livewire_action_returns_403_on_banned_user(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create(['status' => User::STATUS_BANNED]);
        $target->assignRole('user');

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('suspend', $target->id, 'no-op')
            ->assertForbidden();
    }

    public function test_suspend_is_allowed_on_an_active_user(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        $this->assertTrue((new UserPolicy)->suspend($admin, $target));
    }

    // ---------------------------------------------------------------
    // مورد ۵ / بند ۲: Reactivate فقط برای کاربر suspended مجاز است
    // (کاربر Active از قبل چیزی برای Reactivate ندارد).
    // ---------------------------------------------------------------

    public function test_reactivate_is_forbidden_on_an_already_active_user(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        $this->assertFalse((new UserPolicy)->reactivate($admin, $target));
    }

    public function test_reactivate_is_allowed_on_a_suspended_user_by_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->addDays(3),
        ]);
        $target->assignRole('user');

        $this->assertTrue((new UserPolicy)->reactivate($admin, $target));
    }

    // ---------------------------------------------------------------
    // مورد ۵ / بند ۳ و ۴: خنثی‌کردن Ban (Reactivate روی کاربر Banned)
    // فقط با همان اختیار لازم برای خود Ban ممکن است.
    // ---------------------------------------------------------------

    public function test_moderator_cannot_reactivate_a_banned_user(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        // حتی با Permission suspend-users، Moderator نباید بتواند یک Ban
        // را خنثی کند — Suspend و خنثی‌کردن Ban دو اختیار متفاوت‌اند.
        $moderator->givePermissionTo('suspend-users');

        $target = User::factory()->create(['status' => User::STATUS_BANNED]);
        $target->assignRole('user');

        $this->assertFalse((new UserPolicy)->reactivate($moderator, $target));
    }

    public function test_admin_without_ban_users_permission_cannot_reactivate_a_banned_user(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        // عمداً بدون ban-users.

        $target = User::factory()->create(['status' => User::STATUS_BANNED]);
        $target->assignRole('user');

        $this->assertFalse((new UserPolicy)->reactivate($admin, $target));
    }

    public function test_admin_with_ban_users_permission_can_reactivate_a_banned_user(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('ban-users');

        $target = User::factory()->create(['status' => User::STATUS_BANNED]);
        $target->assignRole('user');

        $this->assertTrue((new UserPolicy)->reactivate($admin, $target));
    }

    public function test_owner_can_reactivate_a_banned_user_without_any_explicit_permission(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $target = User::factory()->create(['status' => User::STATUS_BANNED]);
        $target->assignRole('user');

        $this->assertTrue((new UserPolicy)->reactivate($owner, $target));
    }

    public function test_moderator_reactivate_livewire_action_returns_403_on_banned_user(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('suspend-users');

        $target = User::factory()->create(['status' => User::STATUS_BANNED]);
        $target->assignRole('user');

        Livewire::actingAs($moderator)
            ->test(UserManagement::class)
            ->call('reactivate', $target->id)
            ->assertForbidden();
    }

    // ---------------------------------------------------------------
    // مورد ۵ / بند ۵: Ban مقدار suspended_until را پاک می‌کند.
    // ---------------------------------------------------------------

    public function test_ban_clears_suspended_until(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('ban-users');

        $target = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->addDays(5),
        ]);
        $target->assignRole('user');

        session(['auth.password_confirmed_at' => time()]);

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('ban', $target->id, 'escalated from suspension')
            ->assertHasNoErrors();

        $fresh = $target->fresh();
        $this->assertSame(User::STATUS_BANNED, $fresh->status);
        $this->assertNull($fresh->suspended_until);
    }

    // ---------------------------------------------------------------
    // مورد ۶: Permission واقعی Moderator برای Suspend موقت.
    // ---------------------------------------------------------------

    public function test_moderator_without_suspend_users_permission_cannot_suspend(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        // عمداً بدون suspend-users.

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        $this->assertFalse((new UserPolicy)->suspend($moderator, $target));
    }

    public function test_moderator_with_suspend_users_permission_can_suspend_lower_ranked_user(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('suspend-users');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        $this->assertTrue((new UserPolicy)->suspend($moderator, $target));
    }

    public function test_moderator_suspend_livewire_action_returns_403_without_permission(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        Livewire::actingAs($moderator)
            ->test(UserManagement::class)
            ->call('suspend', $target->id, 'no permission')
            ->assertForbidden();
    }

    public function test_moderator_suspend_livewire_action_succeeds_with_permission(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('suspend-users');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        Livewire::actingAs($moderator)
            ->test(UserManagement::class)
            ->call('suspend', $target->id, 'valid report')
            ->assertHasNoErrors();

        $this->assertSame(User::STATUS_SUSPENDED, $target->fresh()->status);
    }

    /**
     * Admin نیازی به Permission اختصاصی برای Suspend ندارد (طبق
     * ROLE_PERMISSION_MATRIX.md ستون «مدیریت کاربران» برای Admin = ✓
     * کامل، بدون قید «با مجوز» — برخلاف Ban که «با مجوز» است).
     */
    public function test_admin_can_suspend_without_any_explicit_permission(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        $this->assertTrue((new UserPolicy)->suspend($admin, $target));
    }

    // ---------------------------------------------------------------
    // Seeder: وجود واقعی Permissionهای جدید بعد از Seed.
    // ---------------------------------------------------------------

    public function test_suspend_users_and_warn_users_permissions_exist_after_seeding(): void
    {
        $this->assertDatabaseHas('permissions', ['name' => 'suspend-users', 'guard_name' => 'web']);
        $this->assertDatabaseHas('permissions', ['name' => 'warn-users', 'guard_name' => 'web']);
    }
}
