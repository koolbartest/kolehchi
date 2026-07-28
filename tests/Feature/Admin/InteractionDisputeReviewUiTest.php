<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\InteractionDisputeReview;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 14D — coverage for the reviewer-only dispute detail/resolve page.
 * Mirrors tests/Feature/Admin/TravelerVerificationReviewUiTest.php's
 * structure and conventions exactly: an owner/requester can never reach
 * this page even for their own Interaction, every action still passes
 * through InteractionService untouched, and resolution is only ever
 * available while the Interaction is `disputed`.
 */
class InteractionDisputeReviewUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeModerator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('resolve-interaction-disputes');

        return $moderator;
    }

    private function makeModeratorWithoutPermission(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        return $moderator;
    }

    private function makeRegularUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function disputedInteraction(?User $owner = null, ?User $requester = null, array $overrides = []): Interaction
    {
        return Interaction::factory()->disputed()->create(array_merge([
            'owner_id' => ($owner ?? User::factory()->create())->id,
            'requester_id' => ($requester ?? User::factory()->create())->id,
        ], $overrides));
    }

    // -----------------------------------------------------------------
    // Access
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $interaction = $this->disputedInteraction();

        $this->get("/admin/interaction-disputes/{$interaction->id}")->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = $this->makeRegularUser();
        $interaction = $this->disputedInteraction();

        $this->actingAs($user)->get("/admin/interaction-disputes/{$interaction->id}")->assertForbidden();
    }

    /**
     * The core security requirement of this Slice: an owner passes
     * InteractionPolicy::view() on their own record, but this page
     * authorizes on the class-level `viewDisputes` ability instead — an
     * owner/requester must never reach their own dispute's reviewer page.
     */
    public function test_owner_cannot_access_the_reviewer_detail_page_for_their_own_dispute(): void
    {
        $owner = $this->makeRegularUser();
        $requester = $this->makeRegularUser();
        $interaction = $this->disputedInteraction($owner, $requester);

        $this->actingAs($owner)->get("/admin/interaction-disputes/{$interaction->id}")->assertForbidden();
    }

    public function test_requester_cannot_access_the_reviewer_detail_page_for_their_own_dispute(): void
    {
        $owner = $this->makeRegularUser();
        $requester = $this->makeRegularUser();
        $interaction = $this->disputedInteraction($owner, $requester);

        $this->actingAs($requester)->get("/admin/interaction-disputes/{$interaction->id}")->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();
        $interaction = $this->disputedInteraction();

        $this->actingAs($moderator)->get("/admin/interaction-disputes/{$interaction->id}")->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();

        $this->actingAs($moderator)->get("/admin/interaction-disputes/{$interaction->id}")->assertOk();
    }

    // -----------------------------------------------------------------
    // Happy path — resolve as completed / cancelled
    // -----------------------------------------------------------------

    public function test_moderator_can_resolve_a_dispute_as_completed(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', 'Owner provided proof the item was delivered as agreed.')
            ->call('resolveAsCompleted')
            ->assertHasNoErrors();

        $fresh = $interaction->fresh();
        $this->assertSame('completed', $fresh->status->value);
        $this->assertSame($moderator->id, $fresh->resolved_by);
        $this->assertNotNull($fresh->resolved_at);
        $this->assertSame('Owner provided proof the item was delivered as agreed.', $fresh->resolution_reason);
    }

    public function test_moderator_can_resolve_a_dispute_as_cancelled(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', 'Neither party could substantiate their side of the dispute.')
            ->call('resolveAsCancelled')
            ->assertHasNoErrors();

        $fresh = $interaction->fresh();
        $this->assertSame('cancelled', $fresh->status->value);
        $this->assertSame($moderator->id, $fresh->resolved_by);
    }

    // -----------------------------------------------------------------
    // Resolution reason validation
    // -----------------------------------------------------------------

    public function test_resolve_without_reason_fails_validation_and_does_not_change_status(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->call('resolveAsCompleted')
            ->assertHasErrors(['resolutionReason' => 'required']);

        $this->assertSame('disputed', $interaction->fresh()->status->value);
    }

    public function test_resolve_with_a_too_short_reason_fails_validation(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', 'too short')
            ->call('resolveAsCompleted')
            ->assertHasErrors(['resolutionReason' => 'min']);

        $this->assertSame('disputed', $interaction->fresh()->status->value);
    }

    public function test_resolve_with_a_too_long_reason_fails_validation(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', str_repeat('a', 1001))
            ->call('resolveAsCancelled')
            ->assertHasErrors(['resolutionReason' => 'max']);

        $this->assertSame('disputed', $interaction->fresh()->status->value);
    }

    // -----------------------------------------------------------------
    // Invalid transitions — safe feedback, not an exception
    // -----------------------------------------------------------------

    public function test_resolving_an_already_completed_interaction_returns_safe_feedback(): void
    {
        $moderator = $this->makeModerator();
        $interaction = Interaction::factory()->completed()->create();

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', 'Attempting to resolve a non-disputed interaction.')
            ->call('resolveAsCompleted')
            ->assertHasErrors(['interaction_dispute'])
            ->assertSee(__('admin.interaction_dispute_not_disputed'));
    }

    public function test_a_dispute_cannot_be_resolved_a_second_time_via_the_ui(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();

        $component = Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction]);

        $component->set('resolutionReason', 'First resolution, siding with completion.')
            ->call('resolveAsCompleted')
            ->assertHasNoErrors();

        $component->set('resolutionReason', 'Second attempt at resolving the same dispute.')
            ->call('resolveAsCancelled')
            ->assertHasErrors(['interaction_dispute'])
            ->assertSee(__('admin.interaction_dispute_not_disputed'));

        $this->assertSame('completed', $interaction->fresh()->status->value);
    }

    // -----------------------------------------------------------------
    // Participant-with-staff-role — direct Livewire call, bypassing route
    // middleware entirely
    // -----------------------------------------------------------------

    /**
     * A participant who also holds staff permission still passes mount()'s
     * class-level `viewDisputes` check (it says nothing about being a
     * participant in *this* Interaction), reaching the resolve action
     * itself — where InteractionService::resolveDisputeAsCompleted()
     * throws AuthorizationException, caught here and surfaced as a safe
     * error, exactly like every other AuthorizationException this
     * Component's resolve() method catches (see its docblock) — not left
     * to propagate as an uncaught exception.
     */
    public function test_participant_who_also_holds_staff_permission_cannot_resolve_their_own_dispute(): void
    {
        $owner = $this->makeModerator();
        $requester = User::factory()->create();
        $interaction = $this->disputedInteraction($owner, $requester);

        Livewire::actingAs($owner)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', 'Trying to resolve my own dispute via direct component access.')
            ->call('resolveAsCompleted')
            ->assertHasErrors(['interaction_dispute'])
            ->assertSee(__('admin.interaction_dispute_not_authorized'));

        $this->assertSame('disputed', $interaction->fresh()->status->value);
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    public function test_page_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();
        Setting::set('maintenance_mode', true);

        $this->actingAs($moderator)->get("/admin/interaction-disputes/{$interaction->id}")->assertStatus(503);
    }

    public function test_resolve_as_completed_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', 'Trying to resolve during maintenance mode.')
            ->call('resolveAsCompleted')
            ->assertStatus(503);

        $this->assertSame('disputed', $interaction->fresh()->status->value);
    }

    public function test_resolve_as_cancelled_is_blocked_during_maintenance_mode(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', 'Trying to resolve during maintenance mode.')
            ->call('resolveAsCancelled')
            ->assertStatus(503);

        $this->assertSame('disputed', $interaction->fresh()->status->value);
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_entry_is_created_for_resolve_as_completed(): void
    {
        $moderator = $this->makeModerator();
        $interaction = $this->disputedInteraction();

        Livewire::actingAs($moderator)->test(InteractionDisputeReview::class, ['interaction' => $interaction])
            ->set('resolutionReason', 'Resolution reason for the audit log entry.')
            ->call('resolveAsCompleted');

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'interaction.dispute_resolved_completed',
            'subject_id' => $interaction->id,
        ]);
    }

    // -----------------------------------------------------------------
    // Detail rendering — required fields
    // -----------------------------------------------------------------

    public function test_detail_page_shows_owner_requester_advertisement_and_dispute_reason(): void
    {
        $moderator = $this->makeModerator();
        $owner = User::factory()->create(['name' => 'Jane Owner']);
        $requester = User::factory()->create(['name' => 'John Requester']);
        $advertisement = Advertisement::factory()->for(User::factory())->published()->create(['title' => 'Disputed Shipment']);
        $contactRequest = ContactRequest::factory()
            ->for($owner, 'owner')->for($requester, 'requester')->accepted()
            ->create(['advertisement_id' => $advertisement->id]);
        $interaction = Interaction::factory()->disputed()->create([
            'contact_request_id' => $contactRequest->id,
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
            'dispute_reason' => 'The package arrived damaged and unusable.',
        ]);

        $response = $this->actingAs($moderator)->get("/admin/interaction-disputes/{$interaction->id}");

        $response->assertOk();
        $response->assertSee('Jane Owner');
        $response->assertSee('John Requester');
        $response->assertSee('Disputed Shipment');
        $response->assertSee('The package arrived damaged and unusable.');
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed(): void
    {
        $moderator = $this->makeModerator();
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $interaction = $this->disputedInteraction($owner);

        $response = $this->actingAs($moderator)->get("/admin/interaction-disputes/{$interaction->id}");

        $response->assertOk();
        $response->assertDontSee('+16045550199');
        $response->assertDontSeeText('owner_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Architecture — no direct model mutation, no repeated business rule
    // -----------------------------------------------------------------

    public function test_review_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/InteractionDisputeReview.php'));

        $this->assertStringNotContainsString('Interaction::create(', $source);
        $this->assertStringNotContainsString('new Interaction(', $source);
        $this->assertStringNotContainsString('$this->interaction->save(', $source);
        $this->assertStringNotContainsString('$this->interaction->update(', $source);
        $this->assertStringNotContainsString('->status =', $source);
        $this->assertStringNotContainsString('->resolved_by =', $source);

        $this->assertStringContainsString('resolveDisputeAsCompleted', $source);
        $this->assertStringContainsString('resolveDisputeAsCancelled', $source);
    }
}
