<?php

namespace Tests\Feature\CommercialAdvertisement;

use App\Models\CommercialAdvertisement;
use App\Models\User;
use App\Policies\CommercialAdvertisementPolicy;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 18B — full staff/moderator/non-staff access matrix for
 * CommercialAdvertisementPolicy. Every ability shares the exact same
 * canModerate() gate (see that Policy's own docblock for why there is no
 * owner/public-actor branch at all in this domain), so one representative
 * ability (update()) is exercised across every actor variation, plus one
 * test per remaining ability confirming it shares the identical gate.
 */
class CommercialAdvertisementPolicyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function policy(): CommercialAdvertisementPolicy
    {
        return new CommercialAdvertisementPolicy;
    }

    private function commercialAdvertisement(): CommercialAdvertisement
    {
        return CommercialAdvertisement::factory()->create();
    }

    // -----------------------------------------------------------------
    // Default-access roles
    // -----------------------------------------------------------------

    public function test_owner_can_update(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->assertTrue($this->policy()->update($owner, $this->commercialAdvertisement()));
    }

    public function test_super_admin_can_update(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->assertTrue($this->policy()->update($superAdmin, $this->commercialAdvertisement()));
    }

    public function test_admin_can_update(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $this->assertTrue($this->policy()->update($admin, $this->commercialAdvertisement()));
    }

    // -----------------------------------------------------------------
    // Moderator — permission-gated
    // -----------------------------------------------------------------

    public function test_moderator_without_permission_cannot_update(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $this->assertFalse($this->policy()->update($moderator, $this->commercialAdvertisement()));
    }

    public function test_moderator_with_permission_can_update(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('manage-commercial-ads');

        $this->assertTrue($this->policy()->update($moderator, $this->commercialAdvertisement()));
    }

    // -----------------------------------------------------------------
    // Regular user — never allowed, regardless of permission
    // -----------------------------------------------------------------

    public function test_regular_user_cannot_update(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->assertFalse($this->policy()->update($user, $this->commercialAdvertisement()));
    }

    public function test_regular_user_with_the_permission_directly_assigned_still_cannot_update(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $user->givePermissionTo('manage-commercial-ads');

        $this->assertFalse($this->policy()->update($user, $this->commercialAdvertisement()));
    }

    // -----------------------------------------------------------------
    // Inactive actor — never allowed, regardless of role
    // -----------------------------------------------------------------

    public function test_suspended_owner_cannot_update(): void
    {
        $owner = User::factory()->suspended()->create();
        $owner->assignRole('owner');

        $this->assertFalse($this->policy()->update($owner, $this->commercialAdvertisement()));
    }

    public function test_banned_admin_cannot_update(): void
    {
        $admin = User::factory()->banned()->create();
        $admin->assignRole('admin');

        $this->assertFalse($this->policy()->update($admin, $this->commercialAdvertisement()));
    }

    // -----------------------------------------------------------------
    // Every other ability shares the identical gate
    // -----------------------------------------------------------------

    public function test_view_any_shares_the_same_gate(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->assertTrue($this->policy()->viewAny($admin));
        $this->assertFalse($this->policy()->viewAny($user));
    }

    public function test_view_shares_the_same_gate(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();
        $user->assignRole('user');
        $ad = $this->commercialAdvertisement();

        $this->assertTrue($this->policy()->view($admin, $ad));
        $this->assertFalse($this->policy()->view($user, $ad));
    }

    public function test_create_shares_the_same_gate(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->assertTrue($this->policy()->create($admin));
        $this->assertFalse($this->policy()->create($user));
    }

    public function test_pause_shares_the_same_gate(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();
        $user->assignRole('user');
        $ad = $this->commercialAdvertisement();

        $this->assertTrue($this->policy()->pause($admin, $ad));
        $this->assertFalse($this->policy()->pause($user, $ad));
    }

    public function test_resume_shares_the_same_gate(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $user = User::factory()->create();
        $user->assignRole('user');
        $ad = $this->commercialAdvertisement();

        $this->assertTrue($this->policy()->resume($admin, $ad));
        $this->assertFalse($this->policy()->resume($user, $ad));
    }
}
