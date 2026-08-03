<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\Dashboard;
use App\Models\Advertisement;
use App\Models\Report;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 19A — coverage for the Admin Dashboard's KPI tiles. Previously
 * untested: this component had zero test coverage before this Phase. The
 * three domain-count tiles (pending_listings/pending_verifications/
 * open_reports) were Phase 1 placeholders (`null`, static "—") until each
 * underlying module existed — they are real Eloquent counts as of this
 * Phase (see Dashboard's own docblock).
 *
 * `$stats` is a plain local array passed to the view via compact('stats'),
 * never a public Livewire property — so KPI-value assertions call
 * render() directly and read the returned View's data, rather than
 * Livewire::test()->assertSet(), which only inspects public properties.
 */
class DashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function stats(): array
    {
        return (new Dashboard)->render()->getData()['stats'];
    }

    // -----------------------------------------------------------------
    // Access control
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_admin_is_allowed(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    // -----------------------------------------------------------------
    // Existing tile regression (User KPIs — previously untested)
    // -----------------------------------------------------------------

    public function test_user_kpi_tiles_report_correct_counts(): void
    {
        $this->makeAdmin(); // the admin itself is an active user too
        User::factory()->count(2)->create(['status' => User::STATUS_ACTIVE]);
        User::factory()->suspended()->create();
        User::factory()->banned()->create();

        $stats = $this->stats();

        $this->assertSame(5, $stats['total_users']);
        $this->assertSame(3, $stats['active_users']);
        $this->assertSame(1, $stats['suspended_users']);
        $this->assertSame(1, $stats['banned_users']);
    }

    // -----------------------------------------------------------------
    // KPI correctness — pending_listings / pending_verifications / open_reports
    // -----------------------------------------------------------------

    public function test_pending_listings_counts_only_pending_review_advertisements(): void
    {
        Advertisement::factory()->count(2)->create(); // default status: pending_review
        Advertisement::factory()->published()->create();
        Advertisement::factory()->rejected()->create();

        $this->assertSame(2, $this->stats()['pending_listings']);
    }

    public function test_pending_verifications_counts_only_pending_traveler_verifications(): void
    {
        TravelerVerification::factory()->count(3)->create(); // default status: pending
        TravelerVerification::factory()->approved()->create();
        TravelerVerification::factory()->rejected()->create();

        $this->assertSame(3, $this->stats()['pending_verifications']);
    }

    public function test_open_reports_counts_only_open_reports(): void
    {
        Report::factory()->count(2)->create(); // default status: open
        Report::factory()->underReview()->create();
        Report::factory()->resolved()->create();
        Report::factory()->dismissed()->create();

        $this->assertSame(2, $this->stats()['open_reports']);
    }

    // -----------------------------------------------------------------
    // Zero state
    // -----------------------------------------------------------------

    public function test_all_three_domain_counts_are_zero_not_null_when_nothing_exists(): void
    {
        $stats = $this->stats();

        $this->assertSame(0, $stats['pending_listings']);
        $this->assertSame(0, $stats['pending_verifications']);
        $this->assertSame(0, $stats['open_reports']);
    }

    /**
     * Asserts the dead "opacity-60" placeholder-tile styling is gone
     * (rather than asserting the page doesn't contain an em-dash anywhere
     * — the page's own <title> legitimately uses "—" as a separator,
     * unrelated to the removed placeholder tiles, so that would be a false
     * signal). test_all_three_domain_counts_are_zero_not_null_when_nothing_exists
     * above is the direct proof the underlying values are real zeroes, not
     * null; this is the corresponding rendering-level check.
     */
    public function test_zero_state_renders_without_the_dead_placeholder_styling(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get('/admin')
            ->assertOk()
            ->assertDontSee('opacity-60', false)
            ->assertSee('0');
    }
}
