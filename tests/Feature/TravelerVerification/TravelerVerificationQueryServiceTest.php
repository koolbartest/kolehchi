<?php

namespace Tests\Feature\TravelerVerification;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\TravelerVerificationQueryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 10A — coverage for TravelerVerificationQueryService: the
 * single entry point for reading traveler verification records. There is no
 * public/guest path here (unlike AdvertisementQueryService::publicQuery()) —
 * see the query service's own docblock.
 */
class TravelerVerificationQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): TravelerVerificationQueryService
    {
        return app(TravelerVerificationQueryService::class);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function makeModerator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        return $moderator;
    }

    // -----------------------------------------------------------------
    // Regular user: restricted to own records, of any status
    // -----------------------------------------------------------------

    public function test_regular_user_sees_only_own_verifications_of_any_status(): void
    {
        $user = $this->makeUser();
        $ownPending = TravelerVerification::factory()->for($user)->create();
        $ownApproved = TravelerVerification::factory()->for($user)->approved()->create();
        TravelerVerification::factory()->create();

        $result = $this->service()->query($user)->get();

        $this->assertCount(2, $result);
        $this->assertTrue($result->contains(fn ($v) => $v->is($ownPending)));
        $this->assertTrue($result->contains(fn ($v) => $v->is($ownApproved)));
    }

    public function test_regular_user_ignores_user_id_filter_for_other_owners(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $ownVerification = TravelerVerification::factory()->for($user)->create();
        TravelerVerification::factory()->for($other)->create();

        $result = $this->service()->query($user, ['user_id' => $other->id])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($ownVerification));
    }

    public function test_regular_user_without_moderate_permission_cannot_see_others_regardless_of_status_filter(): void
    {
        $user = $this->makeUser();
        TravelerVerification::factory()->approved()->create();

        $result = $this->service()->query($user, ['status' => TravelerVerification::STATUS_APPROVED])->get();

        $this->assertCount(0, $result);
    }

    // -----------------------------------------------------------------
    // Staff with moderate permission: sees all records/statuses
    // -----------------------------------------------------------------

    public function test_moderator_without_permission_is_restricted_to_own_verifications(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $own = TravelerVerification::factory()->for($moderator)->create();
        TravelerVerification::factory()->create();

        $result = $this->service()->query($moderator)->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($own));
    }

    public function test_moderator_with_permission_sees_all_verifications(): void
    {
        TravelerVerification::factory()->create();
        TravelerVerification::factory()->approved()->create();
        TravelerVerification::factory()->rejected()->create();

        $result = $this->service()->query($this->makeModerator())->get();

        $this->assertCount(3, $result);
    }

    public function test_moderator_with_permission_can_filter_by_explicit_status(): void
    {
        TravelerVerification::factory()->create();
        $approved = TravelerVerification::factory()->approved()->create();

        $result = $this->service()->query($this->makeModerator(), ['status' => TravelerVerification::STATUS_APPROVED])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($approved));
    }

    public function test_moderator_with_permission_can_filter_by_user_id(): void
    {
        $owner = $this->makeUser();
        $ownedVerification = TravelerVerification::factory()->for($owner)->create();
        TravelerVerification::factory()->create();

        $result = $this->service()->query($this->makeModerator(), ['user_id' => $owner->id])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($ownedVerification));
    }

    public function test_moderator_with_permission_can_filter_by_advertisement_id(): void
    {
        $advertisement = Advertisement::factory()->create();
        $linked = TravelerVerification::factory()->forAdvertisement($advertisement)->create();
        TravelerVerification::factory()->create();

        $result = $this->service()->query($this->makeModerator(), ['advertisement_id' => $advertisement->id])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($linked));
    }

    public function test_moderator_with_permission_can_filter_by_due_for_expiration(): void
    {
        $due = TravelerVerification::factory()->approved()->create(['flight_date' => now()->subDays(2)->toDateString()]);
        TravelerVerification::factory()->approved()->create(['flight_date' => now()->addDays(5)->toDateString()]);
        TravelerVerification::factory()->create(['flight_date' => now()->subDays(5)->toDateString()]);

        $result = $this->service()->query($this->makeModerator(), ['due_for_expiration' => true])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($due));
    }
}
