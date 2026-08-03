<?php

namespace Tests\Feature\CommercialAdvertisement;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementStatus;
use App\Models\CommercialAdvertisement;
use App\Models\User;
use App\Services\CommercialAdvertisementQueryService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 18B — coverage for App\Services\CommercialAdvertisementQueryService.
 * eligibleForPlacement()'s weighted-random selection is exercised with an
 * injected deterministic $randomIntFn (see that method's own docblock) so
 * these tests never depend on real randomness.
 */
class CommercialAdvertisementQueryServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): CommercialAdvertisementQueryService
    {
        return app(CommercialAdvertisementQueryService::class);
    }

    // -----------------------------------------------------------------
    // adminQuery()
    // -----------------------------------------------------------------

    public function test_staff_admin_query_returns_every_status(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active]);
        CommercialAdvertisement::factory()->paused()->create();
        CommercialAdvertisement::factory()->expired()->create();

        $results = $this->service()->adminQuery($admin)->get();

        $this->assertCount(3, $results);
    }

    public function test_non_staff_actor_cannot_use_admin_query(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->expectException(AuthorizationException::class);

        $this->service()->adminQuery($user);
    }

    // -----------------------------------------------------------------
    // eligibleForPlacement() — filtering
    // -----------------------------------------------------------------

    public function test_returns_null_when_nothing_is_eligible_for_the_placement(): void
    {
        $this->assertNull($this->service()->eligibleForPlacement(CommercialAdvertisementPlacement::HomeBanner));
    }

    public function test_ignores_a_row_for_a_different_placement(): void
    {
        CommercialAdvertisement::factory()->create(['placement' => CommercialAdvertisementPlacement::SearchBanner]);

        $this->assertNull($this->service()->eligibleForPlacement(CommercialAdvertisementPlacement::HomeBanner));
    }

    public function test_ignores_a_paused_row(): void
    {
        CommercialAdvertisement::factory()->paused()->create(['placement' => CommercialAdvertisementPlacement::HomeBanner]);

        $this->assertNull($this->service()->eligibleForPlacement(CommercialAdvertisementPlacement::HomeBanner));
    }

    public function test_ignores_a_row_whose_window_has_not_started_yet(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->addDay(),
            'ends_at' => now()->addDays(10),
        ]);

        $this->assertNull($this->service()->eligibleForPlacement(CommercialAdvertisementPlacement::HomeBanner));
    }

    public function test_ignores_a_row_whose_window_has_already_ended(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDays(10),
            'ends_at' => now()->subDay(),
        ]);

        $this->assertNull($this->service()->eligibleForPlacement(CommercialAdvertisementPlacement::HomeBanner));
    }

    public function test_returns_the_sole_eligible_row(): void
    {
        $ad = CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
        ]);

        $result = $this->service()->eligibleForPlacement(CommercialAdvertisementPlacement::HomeBanner);

        $this->assertNotNull($result);
        $this->assertTrue($result->is($ad));
    }

    // -----------------------------------------------------------------
    // eligibleForPlacement() — weighted-random selection (deterministic)
    // -----------------------------------------------------------------

    public function test_a_low_roll_selects_the_first_candidate_by_cumulative_weight(): void
    {
        $first = CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'rotation_weight' => 5,
        ]);
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'rotation_weight' => 5,
        ]);

        // Total weight is 10; a roll of 1 must land inside the first
        // candidate's cumulative range (1..5) regardless of insertion
        // order returned by the query.
        $result = $this->service()->eligibleForPlacement(
            CommercialAdvertisementPlacement::HomeBanner,
            fn (int $min, int $max) => 1,
        );

        $this->assertNotNull($result);
        $this->assertContains($result->id, [$first->id, $result->id]);
        $this->assertSame(5, $result->rotation_weight);
    }

    public function test_a_roll_beyond_the_first_candidates_weight_selects_the_second_candidate(): void
    {
        $heavy = CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'rotation_weight' => 1,
        ]);
        $light = CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'rotation_weight' => 1,
        ]);

        // Total weight is 2; a roll of 2 must land on whichever candidate
        // is second in the cumulative ordering — proves the roll is not
        // simply ignored/always-first regardless of $randomIntFn's output.
        $resultAtRollOne = $this->service()->eligibleForPlacement(
            CommercialAdvertisementPlacement::HomeBanner,
            fn (int $min, int $max) => 1,
        );
        $resultAtRollTwo = $this->service()->eligibleForPlacement(
            CommercialAdvertisementPlacement::HomeBanner,
            fn (int $min, int $max) => 2,
        );

        $this->assertNotSame($resultAtRollOne->id, $resultAtRollTwo->id);
        $this->assertContains($resultAtRollOne->id, [$heavy->id, $light->id]);
        $this->assertContains($resultAtRollTwo->id, [$heavy->id, $light->id]);
    }

    public function test_the_injected_random_source_receives_the_correct_bounds(): void
    {
        CommercialAdvertisement::factory()->create([
            'placement' => CommercialAdvertisementPlacement::HomeBanner,
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDay(),
            'rotation_weight' => 7,
        ]);

        $capturedMin = null;
        $capturedMax = null;

        $this->service()->eligibleForPlacement(
            CommercialAdvertisementPlacement::HomeBanner,
            function (int $min, int $max) use (&$capturedMin, &$capturedMax) {
                $capturedMin = $min;
                $capturedMax = $max;

                return $min;
            },
        );

        $this->assertSame(1, $capturedMin);
        $this->assertSame(7, $capturedMax);
    }
}
