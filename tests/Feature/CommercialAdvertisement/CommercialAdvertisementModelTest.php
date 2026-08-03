<?php

namespace Tests\Feature\CommercialAdvertisement;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementStatus;
use App\Enums\CommercialAdvertisementType;
use App\Models\CommercialAdvertisement;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Phase 18A — domain-foundation coverage only (migration schema, model
 * casts, enum behavior, factory defaults, soft deletes, indexes, and the
 * creator() relationship). No Service/Policy/UI exists yet to test.
 */
class CommercialAdvertisementModelTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------
    // Migration — columns
    // -----------------------------------------------------------------

    public function test_table_has_all_expected_columns(): void
    {
        $expected = [
            'id', 'type', 'placement', 'title', 'body', 'image_path',
            'link_url', 'starts_at', 'ends_at', 'rotation_weight', 'status',
            'created_by', 'created_at', 'updated_at', 'deleted_at',
        ];

        foreach ($expected as $column) {
            $this->assertTrue(
                Schema::hasColumn('commercial_advertisements', $column),
                "Expected column [{$column}] to exist on commercial_advertisements."
            );
        }
    }

    // -----------------------------------------------------------------
    // Migration — indexes
    // -----------------------------------------------------------------

    public function test_table_has_the_placement_status_window_composite_index(): void
    {
        $indexes = Schema::getIndexes('commercial_advertisements');

        $found = collect($indexes)->first(
            fn (array $index) => $index['columns'] === ['placement', 'status', 'starts_at', 'ends_at']
        );

        $this->assertNotNull($found, 'Expected a composite index on [placement, status, starts_at, ends_at].');
    }

    public function test_table_has_a_standalone_status_index(): void
    {
        $indexes = Schema::getIndexes('commercial_advertisements');

        $found = collect($indexes)->first(
            fn (array $index) => $index['columns'] === ['status']
        );

        $this->assertNotNull($found, 'Expected a standalone index on [status].');
    }

    // -----------------------------------------------------------------
    // Model casts
    // -----------------------------------------------------------------

    public function test_type_placement_and_status_cast_to_their_backed_enums(): void
    {
        $ad = CommercialAdvertisement::factory()->create([
            'type' => CommercialAdvertisementType::Banner,
            'placement' => CommercialAdvertisementPlacement::SearchBanner,
            'status' => CommercialAdvertisementStatus::Paused,
        ]);

        $fresh = $ad->fresh();

        $this->assertInstanceOf(CommercialAdvertisementType::class, $fresh->type);
        $this->assertSame(CommercialAdvertisementType::Banner, $fresh->type);

        $this->assertInstanceOf(CommercialAdvertisementPlacement::class, $fresh->placement);
        $this->assertSame(CommercialAdvertisementPlacement::SearchBanner, $fresh->placement);

        $this->assertInstanceOf(CommercialAdvertisementStatus::class, $fresh->status);
        $this->assertSame(CommercialAdvertisementStatus::Paused, $fresh->status);
    }

    public function test_starts_at_ends_at_and_rotation_weight_cast_correctly(): void
    {
        $ad = CommercialAdvertisement::factory()->create([
            'starts_at' => '2026-09-01 00:00:00',
            'ends_at' => '2026-09-30 00:00:00',
            'rotation_weight' => 5,
        ]);

        $fresh = $ad->fresh();

        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $fresh->starts_at);
        $this->assertInstanceOf(\Illuminate\Support\Carbon::class, $fresh->ends_at);
        $this->assertIsInt($fresh->rotation_weight);
        $this->assertSame(5, $fresh->rotation_weight);
    }

    // -----------------------------------------------------------------
    // Model status-check methods
    // -----------------------------------------------------------------

    public function test_is_active_is_paused_and_is_expired_reflect_status(): void
    {
        $active = CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active]);
        $paused = CommercialAdvertisement::factory()->paused()->create();
        $expired = CommercialAdvertisement::factory()->expired()->create();

        $this->assertTrue($active->isActive());
        $this->assertFalse($active->isPaused());
        $this->assertFalse($active->isExpired());

        $this->assertTrue($paused->isPaused());
        $this->assertFalse($paused->isActive());

        $this->assertTrue($expired->isExpired());
        $this->assertFalse($expired->isActive());
    }

    // -----------------------------------------------------------------
    // Enum behavior
    // -----------------------------------------------------------------

    public function test_commercial_advertisement_type_has_exactly_the_expected_cases(): void
    {
        $this->assertSame(['text', 'banner'], array_map(fn ($case) => $case->value, CommercialAdvertisementType::cases()));
    }

    public function test_commercial_advertisement_placement_has_exactly_the_expected_cases(): void
    {
        $this->assertSame(
            ['home_banner', 'search_banner', 'cargo_listing', 'traveler_listing', 'companion_listing'],
            array_map(fn ($case) => $case->value, CommercialAdvertisementPlacement::cases())
        );
    }

    public function test_commercial_advertisement_status_has_exactly_the_expected_cases(): void
    {
        $this->assertSame(['active', 'paused', 'expired'], array_map(fn ($case) => $case->value, CommercialAdvertisementStatus::cases()));
    }

    // -----------------------------------------------------------------
    // Factory defaults and states
    // -----------------------------------------------------------------

    public function test_factory_default_produces_a_valid_text_home_banner_active_row(): void
    {
        $ad = CommercialAdvertisement::factory()->create();

        $this->assertSame(CommercialAdvertisementType::Text, $ad->type);
        $this->assertSame(CommercialAdvertisementPlacement::HomeBanner, $ad->placement);
        $this->assertSame(CommercialAdvertisementStatus::Active, $ad->status);
        $this->assertNull($ad->image_path);
        $this->assertNotNull($ad->body);
        $this->assertSame(1, $ad->rotation_weight);
        $this->assertTrue($ad->starts_at->lessThan($ad->ends_at));
    }

    public function test_factory_banner_state_sets_image_path_and_clears_body(): void
    {
        $ad = CommercialAdvertisement::factory()->banner()->create();

        $this->assertSame(CommercialAdvertisementType::Banner, $ad->type);
        $this->assertNotNull($ad->image_path);
        $this->assertNull($ad->body);
    }

    public function test_factory_text_state_sets_body_and_clears_image_path(): void
    {
        $ad = CommercialAdvertisement::factory()->banner()->text()->create();

        $this->assertSame(CommercialAdvertisementType::Text, $ad->type);
        $this->assertNotNull($ad->body);
        $this->assertNull($ad->image_path);
    }

    public function test_factory_paused_state_sets_paused_status(): void
    {
        $ad = CommercialAdvertisement::factory()->paused()->create();

        $this->assertSame(CommercialAdvertisementStatus::Paused, $ad->status);
    }

    public function test_factory_expired_state_sets_expired_status_and_a_past_window(): void
    {
        $ad = CommercialAdvertisement::factory()->expired()->create();

        $this->assertSame(CommercialAdvertisementStatus::Expired, $ad->status);
        $this->assertTrue($ad->ends_at->isPast());
        $this->assertTrue($ad->starts_at->isPast());
    }

    // -----------------------------------------------------------------
    // Soft deletes
    // -----------------------------------------------------------------

    public function test_soft_deleted_row_is_excluded_from_default_queries(): void
    {
        $ad = CommercialAdvertisement::factory()->create();

        $ad->delete();

        $this->assertNull(CommercialAdvertisement::find($ad->id));
        $this->assertNotNull(CommercialAdvertisement::withTrashed()->find($ad->id));
    }

    public function test_soft_deleted_row_can_be_restored(): void
    {
        $ad = CommercialAdvertisement::factory()->create();
        $ad->delete();

        $ad->restore();

        $this->assertNotNull(CommercialAdvertisement::find($ad->id));
    }

    // -----------------------------------------------------------------
    // Relationships
    // -----------------------------------------------------------------

    public function test_creator_relationship_resolves_the_owning_user(): void
    {
        $user = User::factory()->create();
        $ad = CommercialAdvertisement::factory()->create(['created_by' => $user->id]);

        $this->assertTrue($ad->creator->is($user));
    }

    public function test_created_by_prevents_hard_deletion_of_the_creating_user(): void
    {
        $user = User::factory()->create();
        CommercialAdvertisement::factory()->create(['created_by' => $user->id]);

        $this->expectException(QueryException::class);

        $user->forceDelete();
    }
}
