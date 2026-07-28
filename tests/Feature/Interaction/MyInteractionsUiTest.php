<?php

namespace Tests\Feature\Interaction;

use App\Enums\InteractionStatus;
use App\Http\Livewire\Interactions\MyInteractions;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 14C — the single unified authenticated "My Interactions" page.
 * Mirrors tests/Feature/ContactRequest/ReceivedRequestsUiTest.php and
 * SentRequestsUiTest.php's structure and conventions exactly (scoped
 * findOrFail before every action, maintenance-mode handling, privacy),
 * adapted for a single list that mixes both owner_id and requester_id rows
 * instead of two separate inbox/outbox pages (see
 * App\Http\Livewire\Interactions\MyInteractions's docblock for the full
 * design rationale). No lifecycle logic is re-tested here — that is
 * entirely tests/Feature/Interaction/InteractionServiceTest.php's job; this
 * file only exercises the Livewire wiring around the same Service.
 */
class MyInteractionsUiTest extends TestCase
{
    use RefreshDatabase;

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function interaction(
        ?User $owner = null,
        ?User $requester = null,
        array $overrides = [],
        ?string $advertisementTitle = null,
    ): Interaction {
        $owner ??= $this->activeUser();
        $requester ??= $this->activeUser();

        $advertisement = Advertisement::factory()->for($this->activeUser())->published()->create(
            $advertisementTitle !== null ? ['title' => $advertisementTitle] : []
        );

        $contactRequest = ContactRequest::factory()
            ->for($owner, 'owner')
            ->for($requester, 'requester')
            ->accepted()
            ->create(['advertisement_id' => $advertisement->id]);

        return Interaction::factory()->create(array_merge([
            'contact_request_id' => $contactRequest->id,
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
        ], $overrides));
    }

    // -----------------------------------------------------------------
    // Access
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/my-interactions')->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->get('/my-interactions')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $user = User::factory()->suspended()->create();

        $this->actingAs($user)->get('/my-interactions')->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $user = User::factory()->banned()->create();

        $this->actingAs($user)->get('/my-interactions')->assertForbidden();
    }

    public function test_authenticated_user_can_access_my_interactions(): void
    {
        $this->actingAs($this->activeUser())->get('/my-interactions')->assertOk();
    }

    // -----------------------------------------------------------------
    // Scoping / visibility
    // -----------------------------------------------------------------

    public function test_owner_sees_their_interaction(): void
    {
        $owner = $this->activeUser();
        $this->interaction($owner, null, [], 'Advertisement I Own');

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee('Advertisement I Own');
    }

    public function test_requester_sees_their_interaction(): void
    {
        $requester = $this->activeUser();
        $this->interaction(null, $requester, [], 'Advertisement I Contacted');

        Livewire::actingAs($requester)->test(MyInteractions::class)
            ->assertSee('Advertisement I Contacted');
    }

    public function test_outsider_cannot_see_another_users_interaction(): void
    {
        $this->interaction(null, null, [], 'Someone Elses Interaction');
        $outsider = $this->activeUser();

        Livewire::actingAs($outsider)->test(MyInteractions::class)
            ->assertDontSee('Someone Elses Interaction');
    }

    public function test_unified_list_includes_both_owner_and_requester_records_without_duplicates(): void
    {
        $user = $this->activeUser();
        $this->interaction($user, null, [], 'Interaction Where I Own');
        $this->interaction(null, $user, [], 'Interaction Where I Request');

        Livewire::actingAs($user)->test(MyInteractions::class)
            ->assertSee('Interaction Where I Own')
            ->assertSee('Interaction Where I Request')
            ->assertViewHas('interactions', fn ($interactions) => $interactions->total() === 2);
    }

    public function test_shows_empty_state_when_no_interactions_exist(): void
    {
        Livewire::actingAs($this->activeUser())->test(MyInteractions::class)
            ->assertSee(__('interactions.empty'));
    }

    // -----------------------------------------------------------------
    // Role / status labels
    // -----------------------------------------------------------------

    public function test_role_label_is_owner_when_current_user_is_the_owner(): void
    {
        $owner = $this->activeUser();
        $this->interaction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee(__('interactions.role_owner'))
            ->assertDontSee(__('interactions.role_requester'));
    }

    public function test_role_label_is_requester_when_current_user_is_the_requester(): void
    {
        $requester = $this->activeUser();
        $this->interaction(null, $requester);

        Livewire::actingAs($requester)->test(MyInteractions::class)
            ->assertSee(__('interactions.role_requester'))
            ->assertDontSee(__('interactions.role_owner'));
    }

    public function test_status_label_reflects_the_interactions_current_status(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee(__('interactions.status_active'));

        $interaction->update(['status' => InteractionStatus::Completed, 'completed_at' => now()]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee(__('interactions.status_completed'));
    }

    // -----------------------------------------------------------------
    // Confirm
    // -----------------------------------------------------------------

    public function test_confirm_action_works_through_the_service(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->assertHasNoErrors()
            ->assertSee(__('interactions.confirm_success'));

        $this->assertNotNull($interaction->fresh()->owner_confirmed_at);
    }

    public function test_unrelated_user_cannot_confirm(): void
    {
        $interaction = $this->interaction();
        $outsider = $this->activeUser();

        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($outsider)->test(MyInteractions::class)
            ->call('confirm', $interaction->id);
    }

    // -----------------------------------------------------------------
    // Cancel — appears and works only when allowed
    // -----------------------------------------------------------------

    public function test_cancel_button_appears_before_any_confirmation(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSeeHtml('wire:click="cancel('.$interaction->id.')"');
    }

    public function test_cancel_button_is_hidden_after_a_confirmation(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->assertDontSeeHtml('wire:click="cancel('.$interaction->id.')"');
    }

    public function test_owner_can_cancel_before_any_confirmation(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('cancel', $interaction->id)
            ->assertHasNoErrors()
            ->assertSee(__('interactions.cancel_success'));

        $this->assertDatabaseHas('interactions', ['id' => $interaction->id, 'status' => 'cancelled']);
    }

    public function test_cancellation_is_rejected_with_safe_feedback_after_a_confirmation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->call('cancel', $interaction->id)
            ->assertHasErrors(['interaction'])
            ->assertSee(__('interactions.confirmation_exists'));

        $this->assertSame('active', $interaction->fresh()->status->value);
    }

    public function test_unrelated_user_cannot_cancel(): void
    {
        $interaction = $this->interaction();
        $outsider = $this->activeUser();

        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($outsider)->test(MyInteractions::class)
            ->call('cancel', $interaction->id);
    }

    // -----------------------------------------------------------------
    // Dispute — appears only after exactly one confirmation
    // -----------------------------------------------------------------

    public function test_dispute_button_is_hidden_before_any_confirmation(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertDontSeeHtml('wire:click="toggleDisputeForm('.$interaction->id.')"');
    }

    public function test_dispute_button_appears_after_one_confirmation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);

        Livewire::actingAs($requester)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->assertSeeHtml('wire:click="toggleDisputeForm('.$interaction->id.')"');
    }

    public function test_a_participant_can_open_a_dispute_after_one_confirmation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->set('disputeReasons.'.$interaction->id, 'The item never arrived as described.')
            ->call('dispute', $interaction->id)
            ->assertHasNoErrors()
            ->assertSee(__('interactions.dispute_success'));

        $this->assertDatabaseHas('interactions', [
            'id' => $interaction->id,
            'status' => 'disputed',
            'dispute_reason' => 'The item never arrived as described.',
        ]);
    }

    public function test_dispute_before_any_confirmation_is_rejected_with_safe_feedback(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('disputeReasons.'.$interaction->id, 'Nothing has happened on this interaction yet.')
            ->call('dispute', $interaction->id)
            ->assertHasErrors(['interaction'])
            ->assertSee(__('interactions.dispute_requires_prior_confirmation'));
    }

    public function test_unrelated_user_cannot_dispute(): void
    {
        $interaction = $this->interaction();
        $outsider = $this->activeUser();

        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($outsider)->test(MyInteractions::class)
            ->set('disputeReasons.'.$interaction->id, 'Trying to dispute something I am not part of.')
            ->call('dispute', $interaction->id);
    }

    // -----------------------------------------------------------------
    // Dispute reason validation
    // -----------------------------------------------------------------

    public function test_dispute_requires_a_reason(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->set('disputeReasons.'.$interaction->id, '')
            ->call('dispute', $interaction->id)
            ->assertHasErrors(['interaction'])
            ->assertSee(__('interactions.dispute_reason_invalid'));

        $this->assertSame('active', $interaction->fresh()->status->value);
    }

    public function test_dispute_reason_below_minimum_length_is_rejected(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->set('disputeReasons.'.$interaction->id, 'too short')
            ->call('dispute', $interaction->id)
            ->assertHasErrors(['interaction'])
            ->assertSee(__('interactions.dispute_reason_invalid'));
    }

    public function test_dispute_reason_over_maximum_length_is_rejected(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->set('disputeReasons.'.$interaction->id, str_repeat('a', 1001))
            ->call('dispute', $interaction->id)
            ->assertHasErrors(['interaction'])
            ->assertSee(__('interactions.dispute_reason_invalid'));
    }

    // -----------------------------------------------------------------
    // Invalid transitions
    // -----------------------------------------------------------------

    public function test_confirm_on_a_completed_interaction_returns_safe_feedback(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester, [
            'status' => InteractionStatus::Completed,
            'owner_confirmed_at' => now(),
            'requester_confirmed_at' => now(),
            'completed_at' => now(),
        ]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->assertHasErrors(['interaction'])
            ->assertSee(__('interactions.not_active'));
    }

    // -----------------------------------------------------------------
    // Completed / disputed / cancelled rendering
    // -----------------------------------------------------------------

    public function test_completed_interaction_renders_correctly_without_action_buttons(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester, [
            'status' => InteractionStatus::Completed,
            'owner_confirmed_at' => now(),
            'requester_confirmed_at' => now(),
            'completed_at' => now(),
        ]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee(__('interactions.status_completed'))
            ->assertDontSeeHtml('wire:click="confirm('.$interaction->id.')"')
            ->assertDontSeeHtml('wire:click="cancel('.$interaction->id.')"')
            ->assertDontSeeHtml('wire:click="toggleDisputeForm('.$interaction->id.')"');
    }

    public function test_disputed_interaction_renders_correctly_with_its_reason(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester, [
            'status' => InteractionStatus::Disputed,
            'owner_confirmed_at' => now(),
            'disputed_at' => now(),
            'dispute_reason' => 'The delivery never happened as agreed upon.',
        ]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee(__('interactions.status_disputed'))
            ->assertSee('The delivery never happened as agreed upon.')
            ->assertDontSeeHtml('wire:click="confirm('.$interaction->id.')"');
    }

    public function test_cancelled_interaction_renders_correctly_without_action_buttons(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester, [
            'status' => InteractionStatus::Cancelled,
            'cancelled_at' => now(),
        ]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee(__('interactions.status_cancelled'))
            ->assertDontSeeHtml('wire:click="confirm('.$interaction->id.')"')
            ->assertDontSeeHtml('wire:click="cancel('.$interaction->id.')"');
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    public function test_page_is_blocked_during_maintenance_mode_like_other_authenticated_pages(): void
    {
        $owner = $this->activeUser();
        Setting::set('maintenance_mode', true);

        $this->actingAs($owner)->get('/my-interactions')->assertStatus(503);
    }

    public function test_confirm_is_blocked_during_maintenance_mode(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('confirm', $interaction->id)
            ->assertStatus(503);

        $this->assertNull($interaction->fresh()->owner_confirmed_at);
    }

    public function test_cancel_is_blocked_during_maintenance_mode(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('cancel', $interaction->id)
            ->assertStatus(503);

        $this->assertSame('active', $interaction->fresh()->status->value);
    }

    public function test_dispute_is_blocked_during_maintenance_mode(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interaction($owner, $requester);
        $interaction->update(['requester_confirmed_at' => now()]);
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('disputeReasons.'.$interaction->id, 'Trying to dispute during maintenance mode.')
            ->call('dispute', $interaction->id)
            ->assertStatus(503);

        $this->assertSame('active', $interaction->fresh()->status->value);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $requester = $this->activeUser();
        $this->interaction($owner, $requester);

        Livewire::actingAs($requester)->test(MyInteractions::class)
            ->assertDontSee('+16045550199')
            ->assertDontSeeText('owner_telegram_handle');
    }

    // -----------------------------------------------------------------
    // Rendering / RTL
    // -----------------------------------------------------------------

    public function test_page_renders_successfully_with_rtl_layout(): void
    {
        $owner = $this->activeUser();

        $response = $this->actingAs($owner)->get('/my-interactions');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('interactions.page_title'));
    }
}
