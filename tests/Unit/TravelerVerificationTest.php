<?php

namespace Tests\Unit;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Phase 2 Slice 10A — model-level coverage for the Registered Traveler
 * backend foundation: factory defaults, casts, relationships, status
 * helpers, scopes, the private contact_phone field, and the "active until
 * one day after flight date" expiration rule.
 */
class TravelerVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_creates_verification_with_pending_default_status(): void
    {
        $verification = TravelerVerification::factory()->create();

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->status);
        $this->assertNull($verification->advertisement_id);
    }

    public function test_belongs_to_owning_user(): void
    {
        $user = User::factory()->create();
        $verification = TravelerVerification::factory()->for($user)->create();

        $this->assertTrue($verification->user->is($user));
    }

    public function test_advertisement_link_is_nullable_and_optional(): void
    {
        $advertisement = Advertisement::factory()->create();
        $linked = TravelerVerification::factory()->forAdvertisement($advertisement)->create();
        $unlinked = TravelerVerification::factory()->create();

        $this->assertTrue($linked->advertisement->is($advertisement));
        $this->assertNull($unlinked->advertisement);
    }

    public function test_belongs_to_reviewing_staff_user(): void
    {
        $staff = User::factory()->create();
        $verification = TravelerVerification::factory()->create(['reviewed_by' => $staff->id]);

        $this->assertTrue($verification->reviewedBy->is($staff));
    }

    public function test_flight_date_and_reviewed_at_are_cast(): void
    {
        $verification = TravelerVerification::factory()->create([
            'flight_date' => '2026-08-01',
            'reviewed_at' => '2026-07-20 10:00:00',
        ]);

        $fresh = $verification->fresh();

        $this->assertInstanceOf(Carbon::class, $fresh->flight_date);
        $this->assertInstanceOf(Carbon::class, $fresh->reviewed_at);
    }

    public function test_contact_phone_is_hidden_from_array_and_json_output(): void
    {
        $verification = TravelerVerification::factory()->create(['contact_phone' => '+16045550199']);

        $this->assertArrayNotHasKey('contact_phone', $verification->toArray());
        $this->assertStringNotContainsString('6045550199', $verification->toJson());
    }

    public function test_status_helper_methods_reflect_current_status(): void
    {
        $verification = TravelerVerification::factory()->approved()->create();

        $this->assertTrue($verification->isApproved());
        $this->assertFalse($verification->isPending());
        $this->assertFalse($verification->isRejected());
        $this->assertFalse($verification->isExpired());
        $this->assertFalse($verification->isCancelled());
    }

    public function test_scope_of_status_filters_by_status(): void
    {
        TravelerVerification::factory()->create();
        TravelerVerification::factory()->approved()->create();

        $this->assertSame(1, TravelerVerification::ofStatus(TravelerVerification::STATUS_APPROVED)->count());
    }

    public function test_scope_owned_by_filters_by_user(): void
    {
        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->create();
        TravelerVerification::factory()->create();

        $this->assertSame(1, TravelerVerification::ownedBy($user->id)->count());
    }

    public function test_soft_deletes_verification(): void
    {
        $verification = TravelerVerification::factory()->create();

        $verification->delete();

        $this->assertSoftDeleted($verification);
    }

    // -----------------------------------------------------------------
    // Expiration rule: active until one day after flight date
    // -----------------------------------------------------------------

    public function test_is_due_for_expiration_false_on_flight_date_itself(): void
    {
        $verification = TravelerVerification::factory()->approved()->create(['flight_date' => today()->toDateString()]);

        $this->assertFalse($verification->isDueForExpiration());
    }

    public function test_is_due_for_expiration_false_exactly_one_day_after_flight_date(): void
    {
        $verification = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDay()->toDateString()]);

        $this->assertFalse($verification->isDueForExpiration());
    }

    public function test_is_due_for_expiration_true_two_days_after_flight_date(): void
    {
        $verification = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDays(2)->toDateString()]);

        $this->assertTrue($verification->isDueForExpiration());
    }

    public function test_is_due_for_expiration_false_for_non_approved_status_even_if_past_flight_date(): void
    {
        $verification = TravelerVerification::factory()->create([
            'status' => TravelerVerification::STATUS_PENDING,
            'flight_date' => today()->subDays(5)->toDateString(),
        ]);

        $this->assertFalse($verification->isDueForExpiration());
    }

    public function test_scope_due_for_expiration_matches_is_due_for_expiration(): void
    {
        $due = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDays(2)->toDateString()]);
        $notYetDue = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDay()->toDateString()]);
        TravelerVerification::factory()->create([
            'status' => TravelerVerification::STATUS_PENDING,
            'flight_date' => today()->subDays(5)->toDateString(),
        ]);

        $result = TravelerVerification::dueForExpiration()->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($due));
        $this->assertFalse($notYetDue->isDueForExpiration());
    }

    // -----------------------------------------------------------------
    // Phase 2 Slice 10D — public directory visibility rule: the exact
    // negation of isDueForExpiration()/scopeDueForExpiration()
    // -----------------------------------------------------------------

    public function test_is_publicly_active_true_on_flight_date_itself(): void
    {
        $verification = TravelerVerification::factory()->approved()->create(['flight_date' => today()->toDateString()]);

        $this->assertTrue($verification->isPubliclyActive());
    }

    public function test_is_publicly_active_true_exactly_one_day_after_flight_date(): void
    {
        $verification = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDay()->toDateString()]);

        $this->assertTrue($verification->isPubliclyActive());
    }

    public function test_is_publicly_active_false_two_days_after_flight_date(): void
    {
        $verification = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDays(2)->toDateString()]);

        $this->assertFalse($verification->isPubliclyActive());
    }

    public function test_is_publicly_active_false_for_non_approved_status_even_if_flight_date_is_in_the_future(): void
    {
        foreach ([
            TravelerVerification::STATUS_PENDING,
            TravelerVerification::STATUS_REJECTED,
            TravelerVerification::STATUS_EXPIRED,
            TravelerVerification::STATUS_CANCELLED,
        ] as $status) {
            $verification = TravelerVerification::factory()->create([
                'status' => $status,
                'flight_date' => today()->addDays(5)->toDateString(),
            ]);

            $this->assertFalse($verification->isPubliclyActive(), "Expected status={$status} to not be publicly active");
        }
    }

    public function test_scope_publicly_active_matches_is_publicly_active(): void
    {
        $active = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDay()->toDateString()]);
        $due = TravelerVerification::factory()->approved()->create(['flight_date' => today()->subDays(2)->toDateString()]);
        TravelerVerification::factory()->create([
            'status' => TravelerVerification::STATUS_PENDING,
            'flight_date' => today()->addDays(5)->toDateString(),
        ]);

        $result = TravelerVerification::publiclyActive()->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($active));
        $this->assertFalse($due->isPubliclyActive());
    }
}
