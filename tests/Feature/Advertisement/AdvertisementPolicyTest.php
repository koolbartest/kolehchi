<?php

namespace Tests\Feature\Advertisement;

use App\Models\Advertisement;
use App\Models\User;
use App\Policies\AdvertisementPolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 2 — پوشش AdvertisementPolicy: قوانین موجود Phase 1
 * (Status حساب، Role Hierarchy، Permission) دوباره پیاده نمی‌شوند، فقط
 * از طریق User::canManageListings()/hasAnyRole()/can() فراخوانی می‌شوند
 * (رجوع به docblock خود Policy).
 */
class AdvertisementPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function policy(): AdvertisementPolicy
    {
        return new AdvertisementPolicy;
    }

    public function test_active_verified_user_can_create(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->assertTrue($this->policy()->create($user));
    }

    public function test_suspended_user_cannot_create(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->assertFalse($this->policy()->create($user));
    }

    public function test_banned_user_cannot_create(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->assertFalse($this->policy()->create($user));
    }

    public function test_unverified_user_cannot_create(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->assertFalse($this->policy()->create($user));
    }

    public function test_owner_can_update_own_advertisement(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->update($owner, $advertisement));
    }

    public function test_suspended_owner_cannot_update_own_advertisement(): void
    {
        $owner = User::factory()->suspended()->create();
        $owner->assignRole('user');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->update($owner, $advertisement));
    }

    public function test_non_owner_regular_user_cannot_update(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $other = User::factory()->create();
        $other->assignRole('user');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->update($other, $advertisement));
    }

    public function test_admin_can_update_others_advertisement_without_explicit_permission(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->update($admin, $advertisement));
    }

    public function test_moderator_without_permission_cannot_update_others_advertisement(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->update($moderator, $advertisement));
    }

    public function test_moderator_with_manage_advertisements_permission_can_update_others_advertisement(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('manage-advertisements');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->update($moderator, $advertisement));
    }

    public function test_admin_can_approve(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->traveler()->create();

        $this->assertTrue($this->policy()->approve($admin, $advertisement));
    }

    public function test_regular_user_cannot_approve(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $advertisement = Advertisement::factory()->traveler()->create();

        $this->assertFalse($this->policy()->approve($user, $advertisement));
    }

    public function test_suspended_admin_cannot_moderate(): void
    {
        $admin = User::factory()->suspended()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->traveler()->create();

        $this->assertFalse($this->policy()->approve($admin, $advertisement));
    }

    public function test_banned_admin_cannot_moderate(): void
    {
        $admin = User::factory()->banned()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->traveler()->create();

        $this->assertFalse($this->policy()->approve($admin, $advertisement));
    }

    // -----------------------------------------------------------------
    // cancel() — Phase 16D, narrow owner-only ability, archive() unchanged
    // -----------------------------------------------------------------

    public function test_owner_can_cancel_own_advertisement(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->cancel($owner, $advertisement));
    }

    public function test_suspended_owner_cannot_cancel_own_advertisement(): void
    {
        $owner = User::factory()->suspended()->create();
        $owner->assignRole('user');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->cancel($owner, $advertisement));
    }

    public function test_unverified_owner_cannot_cancel_own_advertisement(): void
    {
        $owner = User::factory()->unverified()->create();
        $owner->assignRole('user');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->cancel($owner, $advertisement));
    }

    public function test_non_owner_regular_user_cannot_cancel(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $other = User::factory()->create();
        $other->assignRole('user');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->cancel($other, $advertisement));
    }

    /**
     * The narrow point of Phase 16D: unlike archive() (canModerate()-gated,
     * unchanged), staff standing alone grants no access through cancel() —
     * a staff member acting on someone else's advertisement must still go
     * through archive(), never this owner-only ability.
     */
    public function test_admin_cannot_cancel_another_users_advertisement_through_this_ability(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->cancel($admin, $advertisement));
    }

    public function test_view_any_is_public(): void
    {
        $this->assertTrue($this->policy()->viewAny(null));
    }

    public function test_guest_can_view_published_advertisement(): void
    {
        $advertisement = Advertisement::factory()->published()->create();

        $this->assertTrue($this->policy()->view(null, $advertisement));
    }

    public function test_guest_cannot_view_pending_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create();

        $this->assertFalse($this->policy()->view(null, $advertisement));
    }

    public function test_owner_can_view_own_pending_advertisement(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->view($owner, $advertisement));
    }

    // -----------------------------------------------------------------
    // retractTelegramPublication() — Phase 17D, cleanup-only staff ability
    // -----------------------------------------------------------------

    public function test_admin_can_retract_telegram_publication_for_an_archived_advertisement(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);

        $this->assertTrue($this->policy()->retractTelegramPublication($admin, $advertisement));
    }

    public function test_admin_cannot_retract_telegram_publication_for_a_published_advertisement(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->published()->create();

        $this->assertFalse($this->policy()->retractTelegramPublication($admin, $advertisement));
    }

    public function test_super_admin_cannot_retract_telegram_publication_for_a_published_advertisement(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');
        $advertisement = Advertisement::factory()->published()->create();

        $this->assertFalse($this->policy()->retractTelegramPublication($superAdmin, $advertisement));
    }

    public function test_regular_user_cannot_retract_telegram_publication(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_REJECTED]);

        $this->assertFalse($this->policy()->retractTelegramPublication($user, $advertisement));
    }

    public function test_moderator_without_permission_cannot_retract_telegram_publication(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);

        $this->assertFalse($this->policy()->retractTelegramPublication($moderator, $advertisement));
    }

    public function test_moderator_with_manage_advertisements_permission_can_retract_telegram_publication(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('manage-advertisements');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_EXPIRED]);

        $this->assertTrue($this->policy()->retractTelegramPublication($moderator, $advertisement));
    }

    public function test_suspended_admin_cannot_retract_telegram_publication(): void
    {
        $admin = User::factory()->suspended()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);

        $this->assertFalse($this->policy()->retractTelegramPublication($admin, $advertisement));
    }

    public function test_admin_can_retract_telegram_publication_for_a_pending_review_advertisement(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $this->assertTrue($this->policy()->retractTelegramPublication($admin, $advertisement));
    }
}
