<?php

namespace Tests\Feature\Admin;

use App\Models\CommercialAdvertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 18C — coverage for the Commercial Advertisement (sponsor
 * placement) admin list. This Component has no business rule of its own
 * (see CommercialAdvertisementManagement's docblock) — this test focuses
 * on access control and UI wiring, not re-covering
 * CommercialAdvertisementServiceTest/CommercialAdvertisementPolicyTest
 * (Phase 18B), which already cover the underlying rules completely.
 */
class CommercialAdvertisementManagementUiTest extends TestCase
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

    private function makeModeratorWithoutPermission(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        return $moderator;
    }

    private function makeModeratorWithPermission(): User
    {
        $moderator = $this->makeModeratorWithoutPermission();
        $moderator->givePermissionTo('manage-commercial-ads');

        return $moderator;
    }

    // -----------------------------------------------------------------
    // Access
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/commercial-advertisements')->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin/commercial-advertisements')->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $this->actingAs($moderator)->get('/admin/commercial-advertisements')->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $this->actingAs($moderator)->get('/admin/commercial-advertisements')->assertOk();
    }

    public function test_admin_is_allowed(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/commercial-advertisements')->assertOk();
    }

    // -----------------------------------------------------------------
    // Listing content
    // -----------------------------------------------------------------

    public function test_lists_a_created_commercial_advertisement(): void
    {
        $admin = $this->makeAdmin();
        CommercialAdvertisement::factory()->create(['title' => 'Sponsor Placement Alpha']);

        $this->actingAs($admin)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertSee('Sponsor Placement Alpha');
    }

    public function test_lists_every_status_not_just_active(): void
    {
        $admin = $this->makeAdmin();
        CommercialAdvertisement::factory()->create(['title' => 'Active Placement']);
        CommercialAdvertisement::factory()->paused()->create(['title' => 'Paused Placement']);
        CommercialAdvertisement::factory()->expired()->create(['title' => 'Expired Placement']);

        $this->actingAs($admin)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertSee('Active Placement')
            ->assertSee('Paused Placement')
            ->assertSee('Expired Placement');
    }

    public function test_status_filter_narrows_the_list(): void
    {
        $admin = $this->makeAdmin();
        CommercialAdvertisement::factory()->create(['title' => 'Active Placement']);
        CommercialAdvertisement::factory()->paused()->create(['title' => 'Paused Placement']);

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Http\Livewire\Admin\CommercialAdvertisementManagement::class)
            ->set('status', 'paused')
            ->assertSee('Paused Placement')
            ->assertDontSee('Active Placement');
    }

    public function test_placement_filter_narrows_the_list(): void
    {
        $admin = $this->makeAdmin();
        CommercialAdvertisement::factory()->create([
            'title' => 'Home Banner Placement',
            'placement' => \App\Enums\CommercialAdvertisementPlacement::HomeBanner,
        ]);
        CommercialAdvertisement::factory()->create([
            'title' => 'Search Banner Placement',
            'placement' => \App\Enums\CommercialAdvertisementPlacement::SearchBanner,
        ]);

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Http\Livewire\Admin\CommercialAdvertisementManagement::class)
            ->set('placement', 'search_banner')
            ->assertSee('Search Banner Placement')
            ->assertDontSee('Home Banner Placement');
    }

    public function test_create_link_is_visible_to_authorized_staff(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertSee(route('admin.commercial-advertisements.create'), false);
    }

    // -----------------------------------------------------------------
    // Phase 18D — pause()/resume() UI wiring. No business rule of its own
    // (see CommercialAdvertisementManagement's docblock) — this does not
    // re-cover CommercialAdvertisementServiceTest/
    // CommercialAdvertisementPolicyTest (Phase 18B), which already cover
    // the underlying transition/authorization rules completely.
    // -----------------------------------------------------------------

    public function test_staff_can_pause_an_active_placement_via_the_component(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create();

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Http\Livewire\Admin\CommercialAdvertisementManagement::class)
            ->call('pause', $ad->id);

        $this->assertSame(\App\Enums\CommercialAdvertisementStatus::Paused, $ad->fresh()->status);
    }

    public function test_staff_can_resume_a_paused_placement_via_the_component(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->paused()->create();

        \Livewire\Livewire::actingAs($admin)
            ->test(\App\Http\Livewire\Admin\CommercialAdvertisementManagement::class)
            ->call('resume', $ad->id);

        $this->assertSame(\App\Enums\CommercialAdvertisementStatus::Active, $ad->fresh()->status);
    }

    // Note: non-staff/insufficiently-permissioned actors cannot reach
    // pause()/resume() at all via this Component — mount() itself gates
    // viewAny() for every actor (see test_regular_user_is_denied and
    // test_moderator_without_permission_is_denied above), so there is no
    // reachable "component mounted, but this specific action is denied"
    // state for those actors to construct a Livewire::test() call against.
    // Direct-call authorization for pause()/resume() is already fully
    // covered at the Service/Policy layer by
    // CommercialAdvertisementServiceTest::test_non_staff_actor_cannot_pause()
    // and CommercialAdvertisementPolicyTest's moderator-without-permission
    // cases (Phase 18B).

    /**
     * Asserts on the exact wire:click call signature rather than the
     * translated button label — several fa translations elsewhere on this
     * page (e.g. the "paused" status badge, "متوقف‌شده") contain the pause
     * label ("توقف") as a plain substring, which would make a naive
     * assertSee/assertDontSee(__('...')) pass or fail for the wrong
     * reason. The wire:click signature is unique and unambiguous.
     */
    public function test_pause_button_is_visible_for_an_active_placement(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertSee("wire:click=\"pause({$ad->id})\"", false);
    }

    public function test_pause_button_is_not_visible_for_a_paused_placement(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->paused()->create();

        $this->actingAs($admin)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertDontSee("wire:click=\"pause({$ad->id})\"", false);
    }

    public function test_resume_button_is_visible_for_a_paused_placement(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->paused()->create();

        $this->actingAs($admin)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertSee("wire:click=\"resume({$ad->id})\"", false);
    }

    public function test_resume_button_is_not_visible_for_an_active_placement(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->create();

        $this->actingAs($admin)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertDontSee("wire:click=\"resume({$ad->id})\"", false);
    }

    public function test_neither_pause_nor_resume_button_is_visible_for_an_expired_placement(): void
    {
        $admin = $this->makeAdmin();
        $ad = CommercialAdvertisement::factory()->expired()->create();

        $this->actingAs($admin)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertDontSee("wire:click=\"pause({$ad->id})\"", false)
            ->assertDontSee("wire:click=\"resume({$ad->id})\"", false);
    }

    public function test_pause_and_resume_buttons_are_visible_to_a_moderator_with_permission(): void
    {
        $moderator = $this->makeModeratorWithPermission();
        $active = CommercialAdvertisement::factory()->create();
        $paused = CommercialAdvertisement::factory()->paused()->create();

        $this->actingAs($moderator)
            ->get('/admin/commercial-advertisements')
            ->assertOk()
            ->assertSee("wire:click=\"pause({$active->id})\"", false)
            ->assertSee("wire:click=\"resume({$paused->id})\"", false);
    }

    // Note: a moderator without manage-commercial-ads cannot view this page
    // at all (CommercialAdvertisementPolicy::canModerate() gates viewAny()
    // too) — already covered by test_moderator_without_permission_is_denied
    // above, so there is no separate "page loads but buttons are hidden"
    // case to test here for that actor.
}
