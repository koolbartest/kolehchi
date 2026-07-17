<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\UserManagement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش Revision 4 مورد ۱۴: Validation دلیل Suspend/Ban و Whitelist مقادیر
 * Status (Role از قبل در RolePermissionTest.php/UserStatusTransitionTest.php
 * پوشش داده شده — رجوع به RoleHierarchy::ASSIGNABLE_ROLES و
 * UserPolicy::assignRole()).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md.
 */
class UserManagementInputValidationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // -----------------------------------------------------------------
    // reason: nullable|string|max:500
    // -----------------------------------------------------------------

    public function test_suspend_rejects_a_reason_longer_than_five_hundred_characters(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        $tooLong = str_repeat('a', 501);

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('suspend', $target->id, $tooLong)
            ->assertHasErrors(['reason']);

        $this->assertSame(User::STATUS_ACTIVE, $target->fresh()->status);
    }

    public function test_suspend_accepts_a_null_reason(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('suspend', $target->id, null)
            ->assertHasNoErrors();

        $this->assertSame(User::STATUS_SUSPENDED, $target->fresh()->status);
    }

    public function test_ban_rejects_a_reason_longer_than_five_hundred_characters(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('ban-users');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        session(['auth.password_confirmed_at' => time()]);

        $tooLong = str_repeat('b', 501);

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('ban', $target->id, $tooLong)
            ->assertHasErrors(['reason']);

        $this->assertSame(User::STATUS_ACTIVE, $target->fresh()->status);
    }

    public function test_ban_accepts_a_reason_within_the_length_limit(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('ban-users');

        $target = User::factory()->create(['status' => User::STATUS_ACTIVE]);
        $target->assignRole('user');

        session(['auth.password_confirmed_at' => time()]);

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('ban', $target->id, 'a perfectly reasonable explanation')
            ->assertHasNoErrors();

        $this->assertSame(User::STATUS_BANNED, $target->fresh()->status);
    }

    // -----------------------------------------------------------------
    // statusFilter: فقط مقادیر واقعی User::STATUSES.
    // -----------------------------------------------------------------

    public function test_an_invalid_status_filter_value_is_ignored_rather_than_applied(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        User::factory()->count(3)->create(['status' => User::STATUS_ACTIVE]);

        $component = Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->set('statusFilter', 'not-a-real-status');

        $users = $component->viewData('users');

        // اگر مقدار نامعتبر مستقیم به WHERE می‌رسید، هیچ رکوردی مطابقت
        // نمی‌داد (نتیجه خالی)؛ رفتار صحیح این است که فیلتر نادیده گرفته
        // شود و همه کاربران (admin + ۳ کاربر ساخته‌شده) برگردند.
        $this->assertGreaterThanOrEqual(4, $users->total());
    }

    public function test_a_valid_status_filter_value_is_applied_correctly(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        User::factory()->count(2)->create(['status' => User::STATUS_SUSPENDED]);
        User::factory()->count(2)->create(['status' => User::STATUS_ACTIVE]);

        $component = Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->set('statusFilter', User::STATUS_SUSPENDED);

        $users = $component->viewData('users');

        $this->assertSame(2, $users->total());
    }

    // -----------------------------------------------------------------
    // API: status filter Whitelist.
    // -----------------------------------------------------------------

    public function test_api_rejects_an_invalid_status_filter_value(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = $admin->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/admin/users?status=not-a-real-status');

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
    }

    public function test_api_accepts_a_valid_status_filter_value(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $token = $admin->createToken('test')->plainTextToken;

        $response = $this->withHeader('Authorization', "Bearer {$token}")
            ->getJson('/api/v1/admin/users?status=suspended');

        $response->assertOk();
    }
}
