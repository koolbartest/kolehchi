<?php

namespace Tests\Feature\Interaction;

use App\Enums\InteractionStatus;
use App\Http\Livewire\Interactions\MyInteractions;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Review;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15C — Participant Review Submission UI, the final required Phase
 * 15C Slice. Coverage for App\Http\Livewire\Interactions\MyInteractions::
 * submitReview()/toggleReviewForm() — the Livewire wiring around
 * App\Services\ReviewService::submit() only. No business-rule logic is
 * re-tested here (that is entirely tests/Feature/Review/ReviewServiceTest.php's
 * job); this file only exercises row-scoping, form visibility, and safe
 * error/success feedback, mirroring MyInteractionsUiTest's exact structure
 * and conventions for confirm()/cancel()/dispute()/reportInteraction().
 */
class MyInteractionsReviewUiTest extends TestCase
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
    ): Interaction {
        $owner ??= $this->activeUser();
        $requester ??= $this->activeUser();

        $advertisement = Advertisement::factory()->for($this->activeUser())->published()->create();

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

    private function completedInteraction(?User $owner = null, ?User $requester = null, array $overrides = []): Interaction
    {
        return $this->interaction($owner, $requester, array_merge([
            'status' => InteractionStatus::Completed,
            'owner_confirmed_at' => now(),
            'requester_confirmed_at' => now(),
            'completed_at' => now(),
        ], $overrides));
    }

    // -----------------------------------------------------------------
    // Form visibility
    // -----------------------------------------------------------------

    public function test_review_open_button_appears_for_a_completed_interaction(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSeeHtml('wire:click="toggleReviewForm('.$interaction->id.')"');
    }

    public function test_review_open_button_is_hidden_for_an_active_interaction(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertDontSeeHtml('wire:click="toggleReviewForm('.$interaction->id.')"');
    }

    public function test_review_form_toggles_open_and_closed(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        $component = Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertDontSeeHtml('wire:click="submitReview('.$interaction->id.')"');

        $component->call('toggleReviewForm', $interaction->id)
            ->assertSeeHtml('wire:click="submitReview('.$interaction->id.')"');

        $component->call('toggleReviewForm', $interaction->id)
            ->assertDontSeeHtml('wire:click="submitReview('.$interaction->id.')"');
    }

    // -----------------------------------------------------------------
    // Successful submission
    // -----------------------------------------------------------------

    public function test_participant_can_submit_a_review_for_a_completed_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 5)
            ->set('reviewBodies.'.$interaction->id, 'Smooth and reliable exchange.')
            ->call('submitReview', $interaction->id)
            ->assertHasNoErrors()
            ->assertSee(__('reviews.submit_success'));

        $this->assertDatabaseHas('reviews', [
            'interaction_id' => $interaction->id,
            'reviewer_id' => $owner->id,
            'reviewee_id' => $requester->id,
            'rating' => 5,
            'body' => 'Smooth and reliable exchange.',
            'status' => 'visible',
        ]);
    }

    public function test_review_body_is_optional(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 3)
            ->call('submitReview', $interaction->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('reviews', [
            'interaction_id' => $interaction->id,
            'reviewer_id' => $owner->id,
            'rating' => 3,
            'body' => null,
        ]);
    }

    public function test_either_participant_may_independently_submit_their_own_review(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 4)
            ->call('submitReview', $interaction->id)
            ->assertHasNoErrors();

        Livewire::actingAs($requester)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 2)
            ->call('submitReview', $interaction->id)
            ->assertHasNoErrors();

        $this->assertSame(2, Review::where('interaction_id', $interaction->id)->count());
    }

    // -----------------------------------------------------------------
    // After submission — summary replaces the form
    // -----------------------------------------------------------------

    public function test_after_submission_the_open_button_is_replaced_with_a_summary(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 5)
            ->set('reviewBodies.'.$interaction->id, 'Excellent, would deal with again.')
            ->call('submitReview', $interaction->id)
            ->assertDontSeeHtml('wire:click="toggleReviewForm('.$interaction->id.')"')
            ->assertSee(__('reviews.your_review_label'))
            ->assertSee('Excellent, would deal with again.')
            ->assertSee(__('reviews.rating_summary', ['rating' => 5]));
    }

    public function test_a_pre_existing_review_shows_the_summary_immediately_without_a_prior_action(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);
        Review::factory()->create([
            'interaction_id' => $interaction->id,
            'reviewer_id' => $owner->id,
            'reviewee_id' => $requester->id,
            'rating' => 4,
            'body' => 'Already reviewed previously.',
        ]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee('Already reviewed previously.')
            ->assertDontSeeHtml('wire:click="toggleReviewForm('.$interaction->id.')"');
    }

    // -----------------------------------------------------------------
    // Duplicate submission / double click
    // -----------------------------------------------------------------

    public function test_a_second_submission_attempt_after_success_is_rejected_with_safe_feedback(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        $component = Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 5)
            ->call('submitReview', $interaction->id)
            ->assertHasNoErrors();

        $component->set('reviewRatings.'.$interaction->id, 1)
            ->call('submitReview', $interaction->id)
            ->assertHasErrors(['review'])
            ->assertSee(__('reviews.duplicate_review'));

        $this->assertSame(1, Review::where('interaction_id', $interaction->id)->where('reviewer_id', $owner->id)->count());
        $this->assertSame(1, AdminAuditLog::where('action', 'review.submitted')->where('subject_id', Review::first()->id)->count());
    }

    // -----------------------------------------------------------------
    // Validation — delegated to ReviewService, never duplicated here
    // -----------------------------------------------------------------

    public function test_submitting_without_selecting_a_rating_returns_safe_feedback(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->call('submitReview', $interaction->id)
            ->assertHasErrors(['review'])
            ->assertSee(__('reviews.rating_invalid'));

        $this->assertSame(0, Review::count());
    }

    public function test_body_over_maximum_length_returns_safe_feedback(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 4)
            ->set('reviewBodies.'.$interaction->id, str_repeat('a', 2001))
            ->call('submitReview', $interaction->id)
            ->assertHasErrors(['review'])
            ->assertSee(__('reviews.body_invalid'));

        $this->assertSame(0, Review::count());
    }

    // -----------------------------------------------------------------
    // Only after completion
    // -----------------------------------------------------------------

    public function test_review_cannot_be_submitted_for_an_active_interaction(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 5)
            ->call('submitReview', $interaction->id)
            ->assertHasErrors(['review'])
            ->assertSee(__('reviews.interaction_not_completed'));

        $this->assertSame(0, Review::count());
    }

    public function test_review_cannot_be_submitted_for_a_disputed_interaction(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->interaction($owner, null, [
            'status' => InteractionStatus::Disputed,
            'owner_confirmed_at' => now(),
            'disputed_at' => now(),
            'dispute_reason' => 'Simulated dispute for review-gating coverage.',
        ]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 5)
            ->call('submitReview', $interaction->id)
            ->assertHasErrors(['review'])
            ->assertSee(__('reviews.interaction_not_completed'));
    }

    // -----------------------------------------------------------------
    // Participant-only
    // -----------------------------------------------------------------

    public function test_outsider_cannot_submit_a_review(): void
    {
        $interaction = $this->completedInteraction();
        $outsider = $this->activeUser();

        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($outsider)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 5)
            ->call('submitReview', $interaction->id);
    }

    // -----------------------------------------------------------------
    // Each participant sees only their own Review
    // -----------------------------------------------------------------

    /**
     * Phase 15D-C superseded the original Phase 15C behavior this test
     * documented (the reviewee never saw the counterpart's review about
     * them at all): reporting a Review requires the reviewee to be able to
     * see it first, so App\Http\Livewire\Interactions\MyInteractions::
     * render() now eager-loads it for them (see
     * App\Models\Interaction::receivedReviews()). The reviewer's own
     * "leave a review" prompt for their own not-yet-submitted review is
     * unaffected and still renders alongside it — see
     * tests/Feature/Report/ReviewReportUiTest.php for the full Report-control
     * coverage this now enables.
     */
    public function test_participant_now_sees_the_other_participants_review_about_them(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);
        Review::factory()->create([
            'interaction_id' => $interaction->id,
            'reviewer_id' => $requester->id,
            'reviewee_id' => $owner->id,
            'body' => 'A private opinion only the requester wrote.',
        ]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertSee('A private opinion only the requester wrote.')
            ->assertSeeHtml('wire:click="toggleReviewForm('.$interaction->id.')"');
    }

    // -----------------------------------------------------------------
    // No permanent deletion / no edit-or-delete controls
    // -----------------------------------------------------------------

    public function test_a_hidden_review_is_still_stored_and_the_open_button_does_not_reappear(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);
        Review::factory()->hidden()->create([
            'interaction_id' => $interaction->id,
            'reviewer_id' => $owner->id,
            'reviewee_id' => $requester->id,
        ]);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->assertDontSeeHtml('wire:click="toggleReviewForm('.$interaction->id.')"');

        $this->assertSame(1, Review::where('interaction_id', $interaction->id)->count());
    }

    public function test_my_interactions_never_edits_or_deletes_a_review(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Interactions/MyInteractions.php'));

        $this->assertStringNotContainsString('Review::create(', $source);
        $this->assertStringNotContainsString('new Review(', $source);
        $this->assertStringNotContainsString('->delete(', $source);
        $this->assertStringNotContainsString('editReview', $source);
        $this->assertStringNotContainsString('deleteReview', $source);
        $this->assertStringNotContainsString('->rating =', $source);
        $this->assertStringNotContainsString('->body =', $source);

        $this->assertStringContainsString('submitReview', $source);
        $this->assertStringContainsString('ReviewService', $source);
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    public function test_submit_review_is_blocked_during_maintenance_mode(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);
        Setting::set('maintenance_mode', true);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 5)
            ->call('submitReview', $interaction->id)
            ->assertStatus(503);

        $this->assertSame(0, Review::count());
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_details_are_displayed_in_the_review_section(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $requester = $this->activeUser();
        $interaction = $this->completedInteraction($owner, $requester);

        Livewire::actingAs($requester)->test(MyInteractions::class)
            ->assertDontSee('+16045550199')
            ->assertDontSeeText('owner_telegram_handle');
    }

    public function test_no_phone_or_telegram_details_are_displayed_after_submitting_a_review(): void
    {
        $owner = $this->activeUser();
        $owner->phone = '+16045550199';
        $owner->save();
        $interaction = $this->completedInteraction($owner);

        Livewire::actingAs($owner)->test(MyInteractions::class)
            ->set('reviewRatings.'.$interaction->id, 5)
            ->call('submitReview', $interaction->id)
            ->assertDontSee('+16045550199');
    }

    // -----------------------------------------------------------------
    // Rendering / RTL
    // -----------------------------------------------------------------

    public function test_review_summary_renders_successfully_with_rtl_layout(): void
    {
        $owner = $this->activeUser();
        $interaction = $this->completedInteraction($owner);

        $response = $this->actingAs($owner)->get('/my-interactions');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
    }
}
