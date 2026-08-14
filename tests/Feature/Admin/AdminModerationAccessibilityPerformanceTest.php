<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\UserManagement;
use App\Models\Advertisement;
use App\Models\CommercialAdvertisement;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\Review;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Sprint 21 admin moderation accessibility/performance pass. Covers only
 * the specific fixes made in this pass: a roles-eager-load fix for the
 * User Management N+1, table header scope="col" for screen-reader table
 * navigation, aria-expanded on the reject/suspend Alpine disclosure
 * toggles, and the mobile-safe date-range grid on the Commercial
 * Advertisement forms. No authorization/policy/business-logic behavior is
 * exercised or changed here — every actor below already has full access
 * via the existing viewAny/viewAnyStatus/viewDisputes abilities, unchanged
 * by this pass.
 */
class AdminModerationAccessibilityPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function owner(): User
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        return $owner;
    }

    // -----------------------------------------------------------------
    // Performance: User Management must not N+1 role names per row.
    // -----------------------------------------------------------------

    public function test_user_management_does_not_issue_one_roles_query_per_user(): void
    {
        $owner = $this->owner();

        User::factory()->count(8)->create()->each(fn (User $u) => $u->assignRole('user'));

        DB::enableQueryLog();

        Livewire::actingAs($owner)->test(UserManagement::class);

        $roleQueries = collect(DB::getQueryLog())
            ->filter(fn (array $entry) => str_contains($entry['query'], 'model_has_roles'));

        DB::disableQueryLog();

        // Eager loading means the roles for the whole page come back in a
        // small, fixed number of queries regardless of row count — this
        // asserts a small ceiling (not "exactly one", to stay robust to
        // incidental query shape) while still failing hard against the old
        // N+1 behavior, which issued one query per user (8 here).
        $this->assertLessThanOrEqual(2, $roleQueries->count());
    }

    // -----------------------------------------------------------------
    // Accessibility: table headers use scope="col".
    // -----------------------------------------------------------------

    public function test_user_management_table_headers_use_scope_col(): void
    {
        $owner = $this->owner();

        $response = $this->actingAs($owner)->get(route('admin.users'));

        $response->assertOk();
        $response->assertSee('<th scope="col" class="p-3 text-right font-medium">', false);
    }

    public function test_audit_log_table_headers_use_scope_col(): void
    {
        $owner = $this->owner();

        $response = $this->actingAs($owner)->get(route('admin.audit-log'));

        $response->assertOk();
        $response->assertSee('<th scope="col" class="p-2 text-right">', false);
    }

    public function test_advertisement_moderation_table_headers_use_scope_col(): void
    {
        $owner = $this->owner();
        Advertisement::factory()->create();

        $response = $this->actingAs($owner)->get(route('admin.advertisements'));

        $response->assertOk();
        $response->assertSee('<th scope="col" class="p-3 text-right font-medium">', false);
    }

    public function test_traveler_verification_moderation_table_headers_use_scope_col(): void
    {
        $owner = $this->owner();
        TravelerVerification::factory()->create();

        $response = $this->actingAs($owner)->get(route('admin.traveler-verifications'));

        $response->assertOk();
        $response->assertSee('<th scope="col" class="p-3 text-right font-medium">', false);
    }

    public function test_interaction_dispute_moderation_table_headers_use_scope_col(): void
    {
        $owner = $this->owner();
        Interaction::factory()->disputed()->create();

        $response = $this->actingAs($owner)->get(route('admin.interaction-disputes'));

        $response->assertOk();
        $response->assertSee('<th scope="col" class="p-2 text-right">', false);
    }

    public function test_report_moderation_table_headers_use_scope_col(): void
    {
        $owner = $this->owner();
        Report::factory()->create();

        $response = $this->actingAs($owner)->get(route('admin.reports'));

        $response->assertOk();
        $response->assertSee('<th scope="col" class="p-2 text-right">', false);
    }

    public function test_review_moderation_table_headers_use_scope_col(): void
    {
        $owner = $this->owner();
        Review::factory()->create();

        $response = $this->actingAs($owner)->get(route('admin.reviews'));

        $response->assertOk();
        $response->assertSee('<th scope="col" class="p-2 text-right">', false);
    }

    public function test_commercial_advertisement_management_table_headers_use_scope_col(): void
    {
        $owner = $this->owner();
        CommercialAdvertisement::factory()->create();

        $response = $this->actingAs($owner)->get(route('admin.commercial-advertisements'));

        $response->assertOk();
        $response->assertSee('<th scope="col" class="p-2 text-right">', false);
    }

    // -----------------------------------------------------------------
    // Accessibility: Alpine reject/suspend disclosure toggles expose state.
    // -----------------------------------------------------------------

    public function test_advertisement_moderation_reject_and_suspend_toggles_have_aria_expanded(): void
    {
        $owner = $this->owner();
        // Reject only shows for a pending-review ad, suspend only for a
        // published one (see advertisement-moderation-actions.blade.php) —
        // both need a row present to exercise each toggle.
        Advertisement::factory()->create();
        Advertisement::factory()->published()->create();

        $response = $this->actingAs($owner)->get(route('admin.advertisements'));

        $response->assertOk();
        $response->assertSee(':aria-expanded="rejecting.toString()"', false);
        $response->assertSee(':aria-expanded="suspending.toString()"', false);
    }

    public function test_traveler_verification_review_reject_toggle_has_aria_expanded(): void
    {
        $owner = $this->owner();
        $verification = TravelerVerification::factory()->create();

        $response = $this->actingAs($owner)->get(route('admin.traveler-verifications.show', $verification));

        $response->assertOk();
        $response->assertSee(':aria-expanded="rejecting.toString()"', false);
    }

    // -----------------------------------------------------------------
    // Responsive: Commercial Advertisement date-range fields stack on mobile.
    // -----------------------------------------------------------------

    public function test_commercial_advertisement_create_date_range_stacks_on_mobile(): void
    {
        $owner = $this->owner();

        $response = $this->actingAs($owner)->get(route('admin.commercial-advertisements.create'));

        $response->assertOk();
        $response->assertSee('grid grid-cols-1 sm:grid-cols-2 gap-4', false);
    }

    public function test_commercial_advertisement_edit_date_range_stacks_on_mobile(): void
    {
        $owner = $this->owner();
        $commercialAdvertisement = CommercialAdvertisement::factory()->create();

        $response = $this->actingAs($owner)->get(route('admin.commercial-advertisements.edit', $commercialAdvertisement));

        $response->assertOk();
        $response->assertSee('grid grid-cols-1 sm:grid-cols-2 gap-4', false);
    }
}
