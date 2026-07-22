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
 * single entry point for reading traveler verification records.
 *
 * Phase 2 Slice 10D — publicQuery() coverage added below: the guest-facing
 * Registered Traveler directory's only data source (see the query
 * service's own docblock for why it's a separate method/filter allow-list
 * from query()/applyFilters()).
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
    // publicQuery(): only publicly active (approved, not due for expiration)
    // -----------------------------------------------------------------

    public function test_public_query_only_returns_publicly_active_verifications(): void
    {
        $active = TravelerVerification::factory()->approved()->create(['flight_date' => now()->addDays(3)->toDateString()]);
        TravelerVerification::factory()->create(); // pending
        TravelerVerification::factory()->rejected()->create();
        TravelerVerification::factory()->cancelled()->create();
        TravelerVerification::factory()->expired()->create();
        TravelerVerification::factory()->approved()->create(['flight_date' => now()->subDays(5)->toDateString()]); // approved but due for expiration

        $result = $this->service()->publicQuery()->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($active));
    }

    public function test_public_query_includes_approved_verification_on_its_flight_date(): void
    {
        $active = TravelerVerification::factory()->approved()->create(['flight_date' => today()->toDateString()]);

        $result = $this->service()->publicQuery()->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($active));
    }

    public function test_public_query_includes_approved_verification_exactly_one_day_after_flight_date(): void
    {
        $active = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDay()->toDateString()]);

        $result = $this->service()->publicQuery()->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($active));
    }

    public function test_public_query_excludes_approved_verification_two_days_after_flight_date(): void
    {
        TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDays(2)->toDateString()]);

        $result = $this->service()->publicQuery()->get();

        $this->assertCount(0, $result);
    }

    public function test_public_query_ignores_status_filter_attempt(): void
    {
        TravelerVerification::factory()->create(); // pending, would otherwise be excluded

        $result = $this->service()->publicQuery(['status' => TravelerVerification::STATUS_APPROVED])->get();

        $this->assertCount(0, $result);
    }

    public function test_public_query_ignores_user_id_filter_attempt(): void
    {
        $owner = $this->makeUser();
        $active = TravelerVerification::factory()->approved()->create(['flight_date' => now()->addDays(3)->toDateString()]);
        TravelerVerification::factory()->for($owner)->create(); // pending, must not leak in via user_id

        $result = $this->service()->publicQuery(['user_id' => $owner->id])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($active));
    }

    public function test_public_query_ignores_owner_search_filter_attempt(): void
    {
        $owner = $this->makeUser();
        TravelerVerification::factory()->for($owner)->create(); // pending

        $result = $this->service()->publicQuery(['owner_search' => $owner->email])->get();

        $this->assertCount(0, $result);
    }

    public function test_public_query_ignores_advertisement_id_filter_attempt(): void
    {
        $advertisement = Advertisement::factory()->create();
        TravelerVerification::factory()->forAdvertisement($advertisement)->create(); // pending

        $result = $this->service()->publicQuery(['advertisement_id' => $advertisement->id])->get();

        $this->assertCount(0, $result);
    }

    public function test_public_query_filters_by_origin_and_destination(): void
    {
        $match = TravelerVerification::factory()->approved()->create([
            'flight_date' => now()->addDays(3)->toDateString(),
            'origin_country' => 'CA', 'origin_city' => 'Vancouver',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);
        TravelerVerification::factory()->approved()->create([
            'flight_date' => now()->addDays(3)->toDateString(),
            'origin_country' => 'CA', 'origin_city' => 'Toronto',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);

        $result = $this->service()->publicQuery([
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
        ])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($match));
    }

    public function test_public_query_filters_by_flight_date_range(): void
    {
        $inRange = TravelerVerification::factory()->approved()->create(['flight_date' => now()->addDays(5)->toDateString()]);
        TravelerVerification::factory()->approved()->create(['flight_date' => now()->addDays(60)->toDateString()]);

        $result = $this->service()->publicQuery([
            'flight_date_from' => now()->toDateString(),
            'flight_date_to' => now()->addDays(10)->toDateString(),
        ])->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($inRange));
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
