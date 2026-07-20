<?php

namespace Tests\Feature\TravelerVerification;

use App\Models\TravelerVerification;
use App\Models\User;
use App\Policies\TravelerVerificationPolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 10A — coverage for TravelerVerificationPolicy. Unlike
 * AdvertisementPolicy, there is no public/guest path here and `admin` alone
 * does not grant moderation — see the policy's own docblock.
 */
class TravelerVerificationPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function policy(): TravelerVerificationPolicy
    {
        return new TravelerVerificationPolicy;
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    // -----------------------------------------------------------------
    // viewAny / view
    // -----------------------------------------------------------------

    public function test_view_any_requires_an_authenticated_actor(): void
    {
        $this->assertFalse($this->policy()->viewAny(null));
        $this->assertTrue($this->policy()->viewAny($this->makeUser()));
    }

    public function test_owner_can_view_own_verification(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->view($owner, $verification));
    }

    public function test_non_owner_regular_user_cannot_view_others_verification(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->view($other, $verification));
    }

    public function test_admin_role_alone_cannot_view_others_verification(): void
    {
        $owner = $this->makeUser();
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->view($admin, $verification));
    }

    public function test_moderator_with_permission_can_view_others_verification(): void
    {
        $owner = $this->makeUser();
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->view($moderator, $verification));
    }

    // -----------------------------------------------------------------
    // create
    // -----------------------------------------------------------------

    public function test_active_verified_user_can_create(): void
    {
        $this->assertTrue($this->policy()->create($this->makeUser()));
    }

    public function test_suspended_user_cannot_create(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->assertFalse($this->policy()->create($user));
    }

    public function test_unverified_user_cannot_create(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->assertFalse($this->policy()->create($user));
    }

    // -----------------------------------------------------------------
    // cancel
    // -----------------------------------------------------------------

    public function test_owner_with_active_account_can_cancel_own_verification(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->cancel($owner, $verification));
    }

    public function test_suspended_owner_cannot_cancel_own_verification(): void
    {
        $owner = User::factory()->suspended()->create();
        $owner->assignRole('user');
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->cancel($owner, $verification));
    }

    public function test_non_owner_without_permission_cannot_cancel_others_verification(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->assertFalse($this->policy()->cancel($other, $verification));
    }

    public function test_moderator_with_permission_can_cancel_others_verification(): void
    {
        $owner = $this->makeUser();
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->assertTrue($this->policy()->cancel($moderator, $verification));
    }

    // -----------------------------------------------------------------
    // approve / reject / viewAnyStatus
    // -----------------------------------------------------------------

    public function test_admin_role_alone_cannot_approve(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $verification = TravelerVerification::factory()->create();

        $this->assertFalse($this->policy()->approve($admin, $verification));
    }

    public function test_moderator_with_permission_can_approve(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');
        $verification = TravelerVerification::factory()->create();

        $this->assertTrue($this->policy()->approve($moderator, $verification));
    }

    public function test_moderator_with_permission_can_reject(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');
        $verification = TravelerVerification::factory()->create();

        $this->assertTrue($this->policy()->reject($moderator, $verification));
    }

    public function test_suspended_moderator_with_permission_cannot_moderate(): void
    {
        $moderator = User::factory()->suspended()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');
        $verification = TravelerVerification::factory()->create();

        $this->assertFalse($this->policy()->approve($moderator, $verification));
    }

    public function test_owner_role_can_approve_via_explicit_role_check(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');
        $verification = TravelerVerification::factory()->create();

        $this->assertTrue($this->policy()->approve($owner, $verification));
    }

    public function test_view_any_status_requires_moderate_permission(): void
    {
        $this->assertFalse($this->policy()->viewAnyStatus($this->makeUser()));

        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        $this->assertTrue($this->policy()->viewAnyStatus($moderator));
    }
}
