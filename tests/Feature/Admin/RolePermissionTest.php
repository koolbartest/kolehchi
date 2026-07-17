<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Policies\UserPolicy;
use App\Support\RoleHierarchy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * پوشش قاعده امنیتی: «هیچ Staff نتواند مجوز بالاتر از خودش اعطا کند» و
 * «هیچ Staff نتواند روی هم‌رتبه یا بالاتر عملیات مدیریتی انجام دهد»
 * (ROLE_PERMISSION_MATRIX.md). وضعیت اجرا: Not Executed.
 */
class RolePermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_admin_cannot_promote_user_to_super_admin(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('user');

        $this->assertFalse((new UserPolicy)->assignRole($admin, $target, 'super_admin'));
    }

    public function test_admin_can_promote_user_to_moderator(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('user');

        $this->assertTrue((new UserPolicy)->assignRole($admin, $target, 'moderator'));
    }

    public function test_super_admin_cannot_demote_or_alter_owner(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->assertFalse((new UserPolicy)->assignRole($superAdmin, $owner, 'admin'));
    }

    public function test_owner_can_assign_any_non_owner_role(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $target = User::factory()->create();
        $target->assignRole('user');

        $this->assertTrue((new UserPolicy)->assignRole($owner, $target, 'super_admin'));
    }

    /**
     * Revision 2 — تست جدید صریح: «owner cannot be assigned through normal
     * role action». حتی خود Owner هم نمی‌تواند از مسیر عمومی assignRole
     * نقش owner اعطا کند — تنها راه ساخت Owner دستور amن `koolbar:seed-owner`
     * است (رفع اشکال گزارش‌شده در بازبینی مستقل).
     */
    public function test_owner_cannot_be_assigned_through_normal_role_action(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $target = User::factory()->create();
        $target->assignRole('user');

        $this->assertFalse((new UserPolicy)->assignRole($owner, $target, 'owner'));
        $this->assertFalse(RoleHierarchy::canGrant(['owner'], 'owner'));
    }

    public function test_role_hierarchy_rank_order_is_consistent(): void
    {
        $this->assertLessThan(RoleHierarchy::rank('super_admin'), RoleHierarchy::rank('owner'));
        $this->assertLessThan(RoleHierarchy::rank('admin'), RoleHierarchy::rank('super_admin'));
        $this->assertLessThan(RoleHierarchy::rank('user'), RoleHierarchy::rank('moderator'));
    }

    /**
     * Revision 2 — تست جدید صریح: «admin cannot suspend or ban higher roles».
     * Admin (rank 2) نباید بتواند روی Super Admin (rank 1، رتبه بالاتر)
     * عملیات Suspend یا Ban انجام دهد.
     */
    public function test_admin_cannot_suspend_or_ban_higher_ranked_staff(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $policy = new UserPolicy;

        $this->assertFalse($policy->suspend($admin, $superAdmin));
        $this->assertFalse($policy->ban($admin, $superAdmin));
    }

    public function test_moderator_cannot_act_on_equal_or_higher_rank_staff(): void
    {
        $moderatorA = User::factory()->create();
        $moderatorA->assignRole('moderator');

        $moderatorB = User::factory()->create();
        $moderatorB->assignRole('moderator');

        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $policy = new UserPolicy;

        // هم‌رتبه: مجاز نیست.
        $this->assertFalse($policy->suspend($moderatorA, $moderatorB));
        // رتبه بالاتر: مجاز نیست.
        $this->assertFalse($policy->suspend($moderatorA, $admin));
    }

    /**
     * Revision 3 مورد ۳: هیچ actor — حتی Owner — نباید بتواند خودش را
     * Ban/Suspend/Reactivate کند یا نقش خودش را از مسیر عمومی تغییر دهد.
     */
    public function test_owner_cannot_ban_self(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->assertFalse((new UserPolicy)->ban($owner, $owner));
    }

    public function test_owner_cannot_suspend_self(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->assertFalse((new UserPolicy)->suspend($owner, $owner));
    }

    public function test_owner_cannot_reactivate_self(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->assertFalse((new UserPolicy)->reactivate($owner, $owner));
    }

    public function test_owner_cannot_change_own_role_via_assign_role(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->assertFalse((new UserPolicy)->assignRole($owner, $owner, 'super_admin'));
    }

    public function test_super_admin_cannot_ban_self(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->assertFalse((new UserPolicy)->ban($superAdmin, $superAdmin));
    }

    public function test_admin_cannot_suspend_self(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->assertFalse((new UserPolicy)->suspend($admin, $admin));
    }

    public function test_admin_cannot_change_own_role(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->assertFalse((new UserPolicy)->assignRole($admin, $admin, 'moderator'));
    }

    /**
     * سطح Endpoint (نه فقط Policy مستقیم): فراخوانی Livewire Action
     * suspend/ban روی خود actor باید 403 برگرداند، نه فقط اینکه Policy
     * false باشد — یعنی مسیر واقعی UI هم مسدود است.
     */
    public function test_self_ban_via_livewire_action_is_forbidden(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        session(['auth.password_confirmed_at' => time()]);

        \Livewire\Livewire::actingAs($owner)
            ->test(\App\Http\Livewire\Admin\UserManagement::class)
            ->call('ban', $owner->id, 'self test')
            ->assertForbidden();

        $owner->refresh();
        $this->assertTrue($owner->isActive());
    }

    public function test_self_suspend_via_livewire_action_is_forbidden(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Http\Livewire\Admin\UserManagement::class)
            ->call('suspend', $admin->id, 'self test')
            ->assertForbidden();

        $admin->refresh();
        $this->assertTrue($admin->isActive());
    }

    /**
     * رفع اشکال Revision 3 مورد ۶: Gate::before نباید هرگز قید Self-action
     * را (که در UserPolicy پیاده‌سازی شده) Bypass کند — حتی برای Owner که
     * از طریق Gate::before به هر Ability دیگری دسترسی کامل دارد.
     */
    public function test_gate_before_owner_bypass_does_not_override_self_ban_restriction(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($owner)->allows('ban', $owner));
        $this->assertFalse(\Illuminate\Support\Facades\Gate::forUser($owner)->allows('suspend', $owner));
    }

    /**
     * رفع اشکال Revision 3 مورد ۶: از طریق Gate::before، Owner باید بدون
     * هیچ Permission واقعی Spatie به یک Ability دلخواه (حتی یکی که هنوز
     * برای هیچ نقشی تعریف نشده) دسترسی داشته باشد.
     */
    public function test_owner_bypasses_arbitrary_ability_via_gate_before(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->assertTrue(\Illuminate\Support\Facades\Gate::forUser($owner)->allows('some-future-ability-not-yet-defined'));
    }

    /**
     * رفع اشکال Revision 3 مورد ۶: UI Endpoint واقعی — لیست نقش‌های
     * grantableRolesFor باید فقط نقش‌های واقعاً مجاز را برگرداند، خالی
     * برای خود actor، و شامل «owner» هرگز نباشد.
     */
    public function test_grantable_roles_for_excludes_self_and_owner(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('user');

        $component = new \App\Http\Livewire\Admin\UserManagement();

        \Illuminate\Support\Facades\Auth::login($admin);

        $rolesForOther = $component->grantableRolesFor($target);
        $this->assertContains('moderator', $rolesForOther);
        $this->assertNotContains('owner', $rolesForOther);
        $this->assertNotContains('super_admin', $rolesForOther);

        $rolesForSelf = $component->grantableRolesFor($admin);
        $this->assertEmpty($rolesForSelf);
    }

    /**
     * End-to-end از طریق Livewire: انتخاب نقش با wire:model آرایه‌ای و
     * فراخوانی assignRole باید واقعاً Role را تغییر دهد (رفع اشکال
     * Revision 3 مورد ۶: قبلاً هیچ UI برای این عملیات وجود نداشت).
     */
    public function test_role_change_via_livewire_ui_actually_changes_the_role(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $target = User::factory()->create();
        $target->assignRole('user');

        session(['auth.password_confirmed_at' => time()]);

        \Livewire\Livewire::actingAs($owner)
            ->test(\App\Http\Livewire\Admin\UserManagement::class)
            ->set("selectedRole.{$target->id}", 'moderator')
            ->call('assignRole', $target->id)
            ->assertHasNoErrors();

        $this->assertTrue($target->fresh()->hasRole('moderator'));
    }

    public function test_admin_can_suspend_lower_ranked_moderator(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $this->assertTrue((new UserPolicy)->suspend($admin, $moderator));
    }
}
