<?php

namespace Tests\Feature\Interaction;

use App\Enums\ContactRequestStatus;
use App\Enums\InteractionStatus;
use App\Exceptions\Interaction\InteractionException;
use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Models\AdminAuditLog;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\User;
use App\Services\InteractionService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Phase 14A — coverage for
 * App\Services\InteractionService::createFromAcceptedContactRequest(),
 * the sole write path for Interaction creation (see the "Creation"
 * section below). Integration coverage for how ContactRequestService::
 * accept() actually triggers this (including the atomic-rollback-on-
 * failure guarantee) lives in
 * tests/Feature/ContactRequest/ContactRequestServiceTest.php, not here.
 *
 * Phase 14B adds coverage for the three lifecycle transitions —
 * confirm()/cancel()/dispute() — in the sections below "Creation". No
 * Livewire/Controller/API surface exists yet for any of this (Phase 14C),
 * and no staff dispute-resolution exists (Phase 14D) — these tests call
 * the Service directly, exactly like the Creation tests above them.
 */
class InteractionServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): InteractionService
    {
        return app(InteractionService::class);
    }

    private function acceptedContactRequest(?User $owner = null, ?User $requester = null): ContactRequest
    {
        return ContactRequest::factory()
            ->for($owner ?? User::factory()->create(), 'owner')
            ->for($requester ?? User::factory()->create(), 'requester')
            ->accepted()
            ->create();
    }

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function activeInteraction(?User $owner = null, ?User $requester = null): Interaction
    {
        return Interaction::factory()->create([
            'owner_id' => ($owner ?? $this->activeUser())->id,
            'requester_id' => ($requester ?? $this->activeUser())->id,
        ]);
    }

    // -----------------------------------------------------------------
    // Creation
    // -----------------------------------------------------------------

    public function test_creates_exactly_one_interaction_for_an_accepted_request(): void
    {
        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $interaction = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $this->assertInstanceOf(Interaction::class, $interaction);
        $this->assertSame(InteractionStatus::Active, $interaction->status);
        $this->assertSame(1, Interaction::where('contact_request_id', $contactRequest->id)->count());
    }

    public function test_interaction_snapshots_owner_and_requester_from_the_contact_request(): void
    {
        $owner = User::factory()->create();
        $requester = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner, $requester);

        $interaction = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $this->assertSame($owner->id, $interaction->owner_id);
        $this->assertSame($requester->id, $interaction->requester_id);
    }

    // -----------------------------------------------------------------
    // Idempotency / duplicate-call safety
    // -----------------------------------------------------------------

    public function test_repeated_calls_for_the_same_contact_request_do_not_create_duplicates(): void
    {
        $owner = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner);

        $first = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);
        $second = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest->fresh());

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, Interaction::where('contact_request_id', $contactRequest->id)->count());
    }

    public function test_repeated_calls_do_not_write_a_duplicate_audit_log_entry(): void
    {
        $owner = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner);

        $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);
        $this->service()->createFromAcceptedContactRequest($owner, $contactRequest->fresh());

        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'interaction.created')->where('subject_id', Interaction::first()->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_a_created_interaction(): void
    {
        $owner = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner);

        $interaction = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $log = AdminAuditLog::where('action', 'interaction.created')
            ->where('subject_id', $interaction->id)
            ->firstOrFail();

        $this->assertSame($owner->id, $log->actor_user_id);
        $this->assertSame(Interaction::class, $log->subject_type);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_persisted_or_returned(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram';
        $owner->save();
        $contactRequest = $this->acceptedContactRequest($owner);

        $interaction = $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $columns = array_keys($interaction->getAttributes());
        $this->assertNotContains('phone', $columns);
        $this->assertNotContains('phone_encrypted', $columns);
        $this->assertNotContains('telegram_username', $columns);
    }

    public function test_audit_log_never_contains_phone_or_telegram_information(): void
    {
        $owner = User::factory()->create();
        $owner->phone = '+16045550199';
        $owner->save();
        $contactRequest = $this->acceptedContactRequest($owner);

        $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        $log = AdminAuditLog::where('action', 'interaction.created')->firstOrFail();
        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Telegram isolation
    // -----------------------------------------------------------------

    public function test_no_telegram_job_or_event_is_triggered(): void
    {
        Queue::fake();
        Http::fake();
        $owner = User::factory()->create();
        $contactRequest = $this->acceptedContactRequest($owner);

        $this->service()->createFromAcceptedContactRequest($owner, $contactRequest);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
        Http::assertNothingSent();
    }

    // ===================================================================
    // Phase 14B — confirm() / cancel() / dispute()
    // ===================================================================

    // -----------------------------------------------------------------
    // Confirmation
    // -----------------------------------------------------------------

    public function test_owner_can_confirm_an_active_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $confirmed = $this->service()->confirm($owner, $interaction);

        $this->assertNotNull($confirmed->owner_confirmed_at);
        $this->assertNull($confirmed->requester_confirmed_at);
        $this->assertSame(InteractionStatus::Active, $confirmed->status);
    }

    public function test_requester_can_confirm_an_active_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $confirmed = $this->service()->confirm($requester, $interaction);

        $this->assertNotNull($confirmed->requester_confirmed_at);
        $this->assertNull($confirmed->owner_confirmed_at);
        $this->assertSame(InteractionStatus::Active, $confirmed->status);
    }

    public function test_interaction_completes_automatically_once_both_parties_confirm(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $this->service()->confirm($owner, $interaction);
        $completed = $this->service()->confirm($requester, $interaction->fresh());

        $this->assertSame(InteractionStatus::Completed, $completed->status);
        $this->assertNotNull($completed->completed_at);
        $this->assertNotNull($completed->owner_confirmed_at);
        $this->assertNotNull($completed->requester_confirmed_at);
    }

    public function test_confirmation_order_does_not_affect_completion(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $this->service()->confirm($requester, $interaction);
        $completed = $this->service()->confirm($owner, $interaction->fresh());

        $this->assertSame(InteractionStatus::Completed, $completed->status);
    }

    // -----------------------------------------------------------------
    // Duplicate confirmation / idempotency
    // -----------------------------------------------------------------

    public function test_repeated_confirmation_by_the_same_party_is_idempotent(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $first = $this->service()->confirm($owner, $interaction);
        $originalConfirmedAt = $first->owner_confirmed_at;

        $second = $this->service()->confirm($owner, $first->fresh());

        $this->assertTrue($originalConfirmedAt->equalTo($second->owner_confirmed_at));
        $this->assertSame(InteractionStatus::Active, $second->status);
    }

    public function test_repeated_confirmation_does_not_write_a_duplicate_audit_log_entry(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $this->service()->confirm($owner, $interaction);
        $this->service()->confirm($owner, $interaction->fresh());

        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'interaction.confirmed')->where('subject_id', $interaction->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // Unauthorized user rejection
    // -----------------------------------------------------------------

    public function test_unrelated_user_cannot_confirm(): void
    {
        $interaction = $this->activeInteraction();
        $outsider = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->confirm($outsider, $interaction);
    }

    public function test_unrelated_user_cannot_cancel(): void
    {
        $interaction = $this->activeInteraction();
        $outsider = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->cancel($outsider, $interaction);
    }

    public function test_unrelated_user_cannot_dispute(): void
    {
        $interaction = $this->activeInteraction();
        $outsider = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->dispute($outsider, $interaction, 'Trying to dispute something I am not part of.');
    }

    public function test_suspended_participant_cannot_confirm(): void
    {
        $owner = User::factory()->suspended()->create();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $this->expectException(AuthorizationException::class);

        $this->service()->confirm($owner, $interaction);
    }

    // -----------------------------------------------------------------
    // Cancellation before confirmation
    // -----------------------------------------------------------------

    public function test_owner_can_cancel_before_any_confirmation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $cancelled = $this->service()->cancel($owner, $interaction);

        $this->assertSame(InteractionStatus::Cancelled, $cancelled->status);
        $this->assertNotNull($cancelled->cancelled_at);
    }

    public function test_requester_can_cancel_before_any_confirmation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $cancelled = $this->service()->cancel($requester, $interaction);

        $this->assertSame(InteractionStatus::Cancelled, $cancelled->status);
    }

    // -----------------------------------------------------------------
    // Cancellation forbidden after either confirmation
    // -----------------------------------------------------------------

    public function test_cancellation_is_forbidden_after_owner_has_confirmed(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        try {
            $this->service()->cancel($requester, $interaction->fresh());
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('confirmation_exists', $e->reason);
        }

        $this->assertSame(InteractionStatus::Active, $interaction->fresh()->status);
    }

    public function test_cancellation_is_forbidden_after_requester_has_confirmed(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($requester, $interaction);

        try {
            $this->service()->cancel($owner, $interaction->fresh());
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('confirmation_exists', $e->reason);
        }
    }

    // -----------------------------------------------------------------
    // Dispute after one confirmation
    // -----------------------------------------------------------------

    public function test_party_can_dispute_after_the_other_partys_confirmation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        $disputed = $this->service()->dispute($requester, $interaction->fresh(), 'The item never arrived as described.');

        $this->assertSame(InteractionStatus::Disputed, $disputed->status);
        $this->assertNotNull($disputed->disputed_at);
        $this->assertSame('The item never arrived as described.', $disputed->dispute_reason);
    }

    public function test_confirming_party_can_also_open_a_dispute(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        $disputed = $this->service()->dispute($owner, $interaction->fresh(), 'Changed my mind, opening a dispute myself.');

        $this->assertSame(InteractionStatus::Disputed, $disputed->status);
    }

    public function test_dispute_before_any_confirmation_is_rejected(): void
    {
        $interaction = $this->activeInteraction();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->dispute($owner, $interaction, 'Nothing has happened yet on this interaction.');
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('dispute_requires_prior_confirmation', $e->reason);
        }

        $this->assertSame(InteractionStatus::Active, $interaction->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Dispute reason validation
    // -----------------------------------------------------------------

    public function test_dispute_requires_a_reason(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        try {
            $this->service()->dispute($requester, $interaction->fresh(), '');
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('dispute_reason_invalid', $e->reason);
        }
    }

    public function test_dispute_reason_below_minimum_length_is_rejected(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        try {
            $this->service()->dispute($requester, $interaction->fresh(), 'too short');
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('dispute_reason_invalid', $e->reason);
        }
    }

    public function test_dispute_reason_over_maximum_length_is_rejected(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        try {
            $this->service()->dispute($requester, $interaction->fresh(), str_repeat('a', 1001));
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('dispute_reason_invalid', $e->reason);
        }
    }

    public function test_an_invalid_dispute_reason_does_not_mutate_the_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        try {
            $this->service()->dispute($requester, $interaction->fresh(), '');
        } catch (InteractionException) {
            // expected
        }

        $fresh = $interaction->fresh();
        $this->assertSame(InteractionStatus::Active, $fresh->status);
        $this->assertNull($fresh->disputed_at);
        $this->assertNull($fresh->dispute_reason);
    }

    // -----------------------------------------------------------------
    // Invalid transitions from completed / disputed / cancelled
    // -----------------------------------------------------------------

    public function test_confirm_on_a_completed_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->completed()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->confirm($owner, $interaction);
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    public function test_confirm_on_a_disputed_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->disputed()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->confirm($owner, $interaction);
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    public function test_confirm_on_a_cancelled_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->cancelled()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->confirm($owner, $interaction);
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    public function test_cancel_on_a_completed_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->completed()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->cancel($owner, $interaction);
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    public function test_cancel_on_a_disputed_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->disputed()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->cancel($owner, $interaction);
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    public function test_cancel_on_a_cancelled_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->cancelled()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->cancel($owner, $interaction);
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    public function test_dispute_on_a_completed_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->completed()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->dispute($owner, $interaction, 'Trying to dispute something already completed.');
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    public function test_dispute_on_a_disputed_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->disputed()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->dispute($owner, $interaction, 'Trying to dispute an already disputed interaction.');
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    public function test_dispute_on_a_cancelled_interaction_is_rejected(): void
    {
        $interaction = Interaction::factory()->cancelled()->create();
        $owner = User::find($interaction->owner_id);

        try {
            $this->service()->dispute($owner, $interaction, 'Trying to dispute an already cancelled interaction.');
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }
    }

    // -----------------------------------------------------------------
    // Audit log assertions
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_a_confirmation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $this->service()->confirm($owner, $interaction);

        $log = AdminAuditLog::where('action', 'interaction.confirmed')
            ->where('subject_id', $interaction->id)
            ->firstOrFail();

        $this->assertSame($owner->id, $log->actor_user_id);
        $this->assertSame(Interaction::class, $log->subject_type);
    }

    public function test_audit_log_is_written_for_completion(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $this->service()->confirm($owner, $interaction);
        $this->service()->confirm($requester, $interaction->fresh());

        $log = AdminAuditLog::where('action', 'interaction.completed')
            ->where('subject_id', $interaction->id)
            ->firstOrFail();

        $this->assertSame('completed', $log->after_json['status']);
    }

    public function test_audit_log_is_written_for_a_cancellation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        $this->service()->cancel($requester, $interaction);

        $log = AdminAuditLog::where('action', 'interaction.cancelled')
            ->where('subject_id', $interaction->id)
            ->firstOrFail();

        $this->assertSame($requester->id, $log->actor_user_id);
    }

    public function test_audit_log_is_written_for_a_dispute(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        $this->service()->dispute($requester, $interaction->fresh(), 'The goods arrived damaged beyond use.');

        $log = AdminAuditLog::where('action', 'interaction.disputed')
            ->where('subject_id', $interaction->id)
            ->firstOrFail();

        $this->assertSame($requester->id, $log->actor_user_id);
        $this->assertSame('The goods arrived damaged beyond use.', $log->after_json['dispute_reason']);
    }

    public function test_dispute_audit_log_never_contains_phone_or_telegram_information(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $requester->phone = '+16045550199';
        $requester->save();
        $interaction = $this->activeInteraction($owner, $requester);
        $this->service()->confirm($owner, $interaction);

        $this->service()->dispute($requester, $interaction->fresh(), 'This never showed up at the agreed location.');

        $log = AdminAuditLog::where('action', 'interaction.disputed')->firstOrFail();
        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Transaction / locking behavior
    // -----------------------------------------------------------------

    public function test_cancel_re_reads_the_row_rather_than_trusting_a_stale_instance(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        // The requester "wins the race" and confirms first.
        $this->service()->confirm($requester, $interaction);

        // The owner's stale in-memory copy still reads no confirmation at all.
        try {
            $this->service()->cancel($owner, $interaction);
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('confirmation_exists', $e->reason);
        }

        $this->assertSame(InteractionStatus::Active, $interaction->fresh()->status);
        $this->assertNotNull($interaction->fresh()->requester_confirmed_at);
    }

    public function test_confirm_re_reads_the_row_rather_than_trusting_a_stale_instance(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->activeInteraction($owner, $requester);

        // The owner "wins the race" and cancels first.
        $this->service()->cancel($owner, $interaction);

        // The requester's stale in-memory copy still reads status=active.
        try {
            $this->service()->confirm($requester, $interaction);
            $this->fail('Expected InteractionException was not thrown.');
        } catch (InteractionException $e) {
            $this->assertSame('not_active', $e->reason);
        }

        $this->assertSame(InteractionStatus::Cancelled, $interaction->fresh()->status);
        $this->assertNull($interaction->fresh()->requester_confirmed_at);
    }
}
