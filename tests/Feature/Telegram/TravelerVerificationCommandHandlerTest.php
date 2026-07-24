<?php

namespace Tests\Feature\Telegram;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\Commands\TravelerVerificationCommandHandler;
use App\Services\Telegram\TravelerVerificationDraftStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11D-2 — conversation-skeleton coverage (start/cancel/
 * step-input), mirroring PostAdvertisementCommandHandlerTest's shape.
 * Cross-draft mutual exclusion (Advertisement vs Registered Traveler) is
 * covered separately in TelegramCommandRouterTest, since that invariant is
 * enforced by the router, not this handler (see this handler's class
 * docblock).
 *
 * Phase 2 Slice 11D-3 — `/confirmverification` coverage: the only path
 * that ever calls TravelerVerificationService::register() from Telegram.
 * Draft retention per rejection type is a deliberate product decision (see
 * TravelerVerificationCommandHandler's class docblock) and is asserted
 * explicitly below, not just the resulting chat message.
 */
class TravelerVerificationCommandHandlerTest extends TestCase
{
    use RefreshDatabase;

    private function handler(): TravelerVerificationCommandHandler
    {
        return app(TravelerVerificationCommandHandler::class);
    }

    private function drafts(): TravelerVerificationDraftStore
    {
        return app(TravelerVerificationDraftStore::class);
    }

    private function linkedUser(int $telegramUserId = 555): User
    {
        $user = User::factory()->create();
        $user->telegram_user_id = $telegramUserId;
        $user->save();

        return $user;
    }

    private function seedConfirmReadyDraft(int $telegramUserId, array $overrides = []): void
    {
        $data = array_merge([
            'origin_country' => null,
            'origin_city' => null,
            'destination_country' => null,
            'destination_city' => null,
            'flight_date' => '2026-09-01',
            'contact_phone' => null,
            'notes' => null,
        ], $overrides);

        $this->drafts()->put($telegramUserId, ['step' => 'confirm', 'data' => $data]);
    }

    // -----------------------------------------------------------------
    // /verify
    // -----------------------------------------------------------------

    public function test_verify_by_unlinked_account_sends_link_instructions_and_creates_no_draft(): void
    {
        Http::fake();

        $this->handler()->start(12345, 999999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
        $this->assertNull($this->drafts()->get(999999));
    }

    public function test_verify_by_linked_account_starts_a_draft_and_prompts_for_origin_country(): void
    {
        Http::fake();
        $this->linkedUser(555);

        $this->handler()->start(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_prompt_origin_country'));
        $this->assertSame(['step' => 'origin_country', 'data' => []], $this->drafts()->get(555));
    }

    public function test_verify_with_an_already_active_draft_warns_and_does_not_overwrite_it(): void
    {
        Http::fake();
        $this->linkedUser(555);

        $this->handler()->start(12345, 555);
        $this->handler()->handleStepInput(12345, 555, '-');
        $draftBefore = $this->drafts()->get(555);

        $this->handler()->start(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_draft_already_active'));
        $this->assertSame($draftBefore, $this->drafts()->get(555));
    }

    // -----------------------------------------------------------------
    // /cancelverification (draft-only in this slice)
    // -----------------------------------------------------------------

    public function test_cancelverification_by_unlinked_account_with_no_active_draft_sends_link_instructions(): void
    {
        Http::fake();

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_cancelverification_with_no_active_draft_and_nothing_cancelable_sends_a_safe_message(): void
    {
        Http::fake();
        $this->linkedUser(555);

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_nothing_to_cancel'));
    }

    public function test_cancelverification_clears_an_active_draft(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancelled'));
        $this->assertNull($this->drafts()->get(555));
    }

    /**
     * Slice 11D-4: an active draft always takes priority over an existing
     * database record — cancel() only ever discards the draft here, even
     * though the user also has a real pending request sitting in the
     * database. Cancelling that database record (without an active draft)
     * is covered in the "/cancelverification — Slice 11D-4" section below.
     */
    public function test_cancelverification_with_an_active_draft_never_touches_an_existing_pending_database_record(): void
    {
        Http::fake();
        $user = $this->linkedUser(555);
        $existing = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);
        $this->handler()->start(12345, 555);

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancelled'));
        $this->assertSame(TravelerVerification::STATUS_PENDING, $existing->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Step-by-step collection
    // -----------------------------------------------------------------

    public function test_step_input_with_no_active_draft_is_silently_ignored(): void
    {
        Http::fake();

        $this->handler()->handleStepInput(12345, 555, 'hello');

        Http::assertNothingSent();
    }

    public function test_optional_step_can_be_skipped_with_a_dash_and_stores_null(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);

        $this->handler()->handleStepInput(12345, 555, '-');

        $draft = $this->drafts()->get(555);
        $this->assertSame('origin_city', $draft['step']);
        $this->assertNull($draft['data']['origin_country']);
    }

    public function test_required_flight_date_step_cannot_be_skipped(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);
        foreach (['-', '-', '-', '-'] as $reply) {
            $this->handler()->handleStepInput(12345, 555, $reply);
        }

        $this->handler()->handleStepInput(12345, 555, '-');

        $this->assertSame('flight_date', $this->drafts()->get(555)['step']);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_required_field'));
    }

    public function test_invalid_flight_date_is_rejected_and_does_not_advance_the_step(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);
        foreach (['-', '-', '-', '-'] as $reply) {
            $this->handler()->handleStepInput(12345, 555, $reply);
        }

        $this->handler()->handleStepInput(12345, 555, 'not-a-date');

        $this->assertSame('flight_date', $this->drafts()->get(555)['step']);
    }

    public function test_origin_country_longer_than_two_letters_is_rejected(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);

        $this->handler()->handleStepInput(12345, 555, 'CANADA');

        $this->assertSame('origin_country', $this->drafts()->get(555)['step']);
    }

    public function test_completing_all_steps_reaches_confirm_with_a_summary_and_creates_no_verification(): void
    {
        Http::fake();
        $this->linkedUser(555);

        $this->handler()->start(12345, 555);
        $this->handler()->handleStepInput(12345, 555, 'CA'); // origin_country
        $this->handler()->handleStepInput(12345, 555, 'Vancouver'); // origin_city
        $this->handler()->handleStepInput(12345, 555, 'IR'); // destination_country
        $this->handler()->handleStepInput(12345, 555, 'Tehran'); // destination_city
        $this->handler()->handleStepInput(12345, 555, '2026-09-01'); // flight_date
        $this->handler()->handleStepInput(12345, 555, '-'); // contact_phone
        $this->handler()->handleStepInput(12345, 555, '-'); // notes

        $draft = $this->drafts()->get(555);
        $this->assertSame('confirm', $draft['step']);
        $this->assertSame(0, TravelerVerification::query()->count());

        Http::assertSent(fn ($request) => str_contains($request['text'], __('telegram.verify_summary_title'))
            && str_contains($request['text'], 'Tehran')
            && str_contains($request['text'], __('telegram.verify_summary_footer')));
    }

    public function test_plain_text_at_confirm_step_re_shows_the_summary_and_does_not_submit(): void
    {
        Http::fake();
        $this->linkedUser(555);
        $this->handler()->start(12345, 555);
        foreach (['-', '-', '-', '-', '2026-09-01', '-', '-'] as $reply) {
            $this->handler()->handleStepInput(12345, 555, $reply);
        }

        $this->handler()->handleStepInput(12345, 555, 'anything');

        $this->assertSame('confirm', $this->drafts()->get(555)['step']);
        $this->assertSame(0, TravelerVerification::query()->count());
        Http::assertSent(fn ($request) => str_contains($request['text'], __('telegram.verify_summary_title')));
    }

    // -----------------------------------------------------------------
    // No advertisement_id ever collected
    // -----------------------------------------------------------------

    public function test_advertisement_id_is_never_a_conversation_step(): void
    {
        Http::fake();
        $this->linkedUser(555);

        $this->handler()->start(12345, 555);
        foreach (['-', '-', '-', '-', '2026-09-01', '-', '-'] as $reply) {
            $this->handler()->handleStepInput(12345, 555, $reply);
        }

        $draft = $this->drafts()->get(555);
        $this->assertArrayNotHasKey('advertisement_id', $draft['data']);
    }

    // -----------------------------------------------------------------
    // Actor re-resolved on every step
    // -----------------------------------------------------------------

    public function test_unlinking_mid_conversation_aborts_the_draft_on_the_next_step(): void
    {
        Http::fake();
        $user = $this->linkedUser(555);
        $this->handler()->start(12345, 555);
        $this->handler()->handleStepInput(12345, 555, '-');

        $user->telegram_user_id = null;
        $user->save();

        $this->handler()->handleStepInput(12345, 555, 'Vancouver');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
        $this->assertNull($this->drafts()->get(555));
    }

    // -----------------------------------------------------------------
    // /confirmverification — Slice 11D-3
    // -----------------------------------------------------------------

    public function test_confirmverification_creates_a_pending_traveler_verification_and_clears_the_draft(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $this->seedConfirmReadyDraft(555, [
            'origin_city' => 'Vancouver',
            'destination_city' => 'Tehran',
            'flight_date' => '2026-09-01',
        ]);

        $this->handler()->confirm(12345, 555);

        $this->assertDatabaseHas('traveler_verifications', [
            'user_id' => $user->id,
            'status' => TravelerVerification::STATUS_PENDING,
            'advertisement_id' => null,
            'origin_city' => 'Vancouver',
            'destination_city' => 'Tehran',
        ]);
        $this->assertNull($this->drafts()->get(555));
        Http::assertSent(fn ($request) => str_contains($request['text'], TravelerVerification::STATUS_PENDING));
    }

    public function test_confirmverification_success_message_never_contains_the_contact_phone(): void
    {
        Http::fake();
        $this->linkedUser();
        $this->seedConfirmReadyDraft(555, ['contact_phone' => '+16045550199']);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => ! str_contains($request['text'], '+16045550199'));
    }

    // -----------------------------------------------------------------
    // No draft / wrong step
    // -----------------------------------------------------------------

    public function test_confirmverification_with_no_active_draft_sends_a_safe_message_and_creates_nothing(): void
    {
        Http::fake();
        $this->linkedUser();

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_no_active_draft'));
        $this->assertSame(0, TravelerVerification::query()->count());
    }

    public function test_confirmverification_while_still_mid_conversation_sends_a_safe_message_and_creates_nothing(): void
    {
        Http::fake();
        $this->linkedUser();
        $this->drafts()->put(555, ['step' => 'flight_date', 'data' => []]);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_no_active_draft'));
        $this->assertSame(0, TravelerVerification::query()->count());
    }

    // -----------------------------------------------------------------
    // Unlinked at confirm time — draft always cleared
    // -----------------------------------------------------------------

    public function test_confirmverification_with_unlinked_account_clears_the_draft_and_creates_nothing(): void
    {
        Http::fake();
        $this->seedConfirmReadyDraft(999999);

        $this->handler()->confirm(12345, 999999);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_confirm_unlinked'));
        $this->assertNull($this->drafts()->get(999999));
        $this->assertSame(0, TravelerVerification::query()->count());
    }

    // -----------------------------------------------------------------
    // Authorization rejection — draft retained
    // -----------------------------------------------------------------

    public function test_suspended_user_is_rejected_with_a_safe_message_and_the_draft_is_kept(): void
    {
        Http::fake();
        $user = User::factory()->suspended()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->seedConfirmReadyDraft(555);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_not_authorized'));
        $this->assertNotNull($this->drafts()->get(555));
        $this->assertSame(0, TravelerVerification::query()->count());
    }

    public function test_unverified_email_user_is_rejected_with_a_safe_message_and_the_draft_is_kept(): void
    {
        Http::fake();
        $user = User::factory()->unverified()->create();
        $user->telegram_user_id = 555;
        $user->save();

        $this->seedConfirmReadyDraft(555);

        $this->handler()->confirm(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_not_authorized'));
        $this->assertNotNull($this->drafts()->get(555));
        $this->assertSame(0, TravelerVerification::query()->count());
    }

    // -----------------------------------------------------------------
    // Idempotency
    // -----------------------------------------------------------------

    public function test_confirming_twice_in_a_row_only_creates_one_traveler_verification(): void
    {
        Http::fake();
        $this->linkedUser();
        $this->seedConfirmReadyDraft(555);

        $this->handler()->confirm(12345, 555);
        $this->handler()->confirm(12345, 555);

        $this->assertSame(1, TravelerVerification::query()->count());
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_no_active_draft'));
    }

    public function test_confirm_while_lock_is_already_held_sends_a_retry_message_and_creates_nothing(): void
    {
        Http::fake();
        $this->linkedUser();
        $this->seedConfirmReadyDraft(555);

        $lock = Cache::lock('telegram_verify_confirm:555', 15);
        $lock->get();

        try {
            $this->handler()->confirm(12345, 555);

            Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_confirm_in_progress'));
            $this->assertSame(0, TravelerVerification::query()->count());
            $this->assertNotNull($this->drafts()->get(555));
        } finally {
            $lock->release();
        }
    }

    // -----------------------------------------------------------------
    // Existing pending/approved request — unchanged Service behavior
    // -----------------------------------------------------------------

    public function test_confirmverification_still_succeeds_when_the_user_already_has_a_pending_request(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);
        $this->seedConfirmReadyDraft(555);

        $this->handler()->confirm(12345, 555);

        $this->assertSame(2, TravelerVerification::query()->where('user_id', $user->id)->count());
    }

    // -----------------------------------------------------------------
    // /cancelverification — cancelling an already-submitted request
    // (Slice 11D-4). No active draft in any test below, unless noted.
    // -----------------------------------------------------------------

    public function test_cancelverification_cancels_the_users_only_pending_request(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $verification = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);

        $this->handler()->cancel(12345, 555);

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_success', ['id' => $verification->id]));
    }

    public function test_cancelverification_cancels_the_users_only_approved_request(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $verification = TravelerVerification::factory()->approved()->for($user)->create();

        $this->handler()->cancel(12345, 555);

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $verification->fresh()->status);
    }

    public function test_cancelverification_with_multiple_cancelable_requests_lists_them_and_cancels_none(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $first = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);
        $second = TravelerVerification::factory()->approved()->for($user)->create();

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => str_contains($request['text'], "#{$first->id}")
            && str_contains($request['text'], "#{$second->id}"));
        $this->assertSame(TravelerVerification::STATUS_PENDING, $first->fresh()->status);
        $this->assertSame(TravelerVerification::STATUS_APPROVED, $second->fresh()->status);
    }

    public function test_cancelverification_with_an_explicit_id_cancels_only_that_request(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $first = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);
        $second = TravelerVerification::factory()->approved()->for($user)->create();

        $this->handler()->cancel(12345, 555, (string) $second->id);

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $second->fresh()->status);
        $this->assertSame(TravelerVerification::STATUS_PENDING, $first->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_success', ['id' => $second->id]));
    }

    // -----------------------------------------------------------------
    // Ownership — another user's request is never visible or cancelable
    // -----------------------------------------------------------------

    public function test_cancelverification_with_an_id_belonging_to_another_user_is_rejected_without_disclosing_it_exists(): void
    {
        Http::fake();
        $this->linkedUser();
        $otherUser = User::factory()->create();
        $otherVerification = TravelerVerification::factory()->for($otherUser)->create(['status' => TravelerVerification::STATUS_PENDING]);

        $this->handler()->cancel(12345, 555, (string) $otherVerification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_not_found'));
        $this->assertSame(TravelerVerification::STATUS_PENDING, $otherVerification->fresh()->status);
    }

    public function test_cancelverification_with_a_nonexistent_id_sends_the_same_not_found_message(): void
    {
        Http::fake();
        $this->linkedUser();

        $this->handler()->cancel(12345, 555, '999999');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_not_found'));
    }

    public function test_cancelverification_with_a_non_numeric_argument_sends_the_not_found_message(): void
    {
        Http::fake();
        $this->linkedUser();

        $this->handler()->cancel(12345, 555, 'abc');

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_not_found'));
    }

    // -----------------------------------------------------------------
    // Unlinked account
    // -----------------------------------------------------------------

    public function test_cancelverification_by_unlinked_account_makes_no_database_change(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $verification = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);

        $this->handler()->cancel(12345, 999999, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Already terminal — cannot be cancelled again
    // -----------------------------------------------------------------

    public function test_cancelling_an_already_cancelled_request_again_is_idempotent(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $verification = TravelerVerification::factory()->cancelled()->for($user)->create();

        $this->handler()->cancel(12345, 555, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_not_cancelable'));
        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $verification->fresh()->status);
    }

    public function test_cancelverification_twice_in_a_row_only_cancels_once(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $verification = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);

        $this->handler()->cancel(12345, 555);
        $this->handler()->cancel(12345, 555);

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_nothing_to_cancel'));
    }

    public function test_rejected_request_cannot_be_cancelled(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $verification = TravelerVerification::factory()->rejected()->for($user)->create();

        $this->handler()->cancel(12345, 555, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_not_cancelable'));
        $this->assertSame(TravelerVerification::STATUS_REJECTED, $verification->fresh()->status);
    }

    public function test_expired_request_cannot_be_cancelled(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $verification = TravelerVerification::factory()->expired()->for($user)->create();

        $this->handler()->cancel(12345, 555, (string) $verification->id);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_not_cancelable'));
        $this->assertSame(TravelerVerification::STATUS_EXPIRED, $verification->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Race / duplicate command
    // -----------------------------------------------------------------

    public function test_cancelverification_while_lock_is_already_held_sends_a_retry_message_and_changes_nothing(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        $verification = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);

        $lock = Cache::lock('telegram_verify_cancel:555', 15);
        $lock->get();

        try {
            $this->handler()->cancel(12345, 555);

            Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_in_progress'));
            $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
        } finally {
            $lock->release();
        }
    }

    // -----------------------------------------------------------------
    // No sensitive information disclosure
    // -----------------------------------------------------------------

    public function test_cancelverification_success_message_never_contains_the_contact_phone(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        TravelerVerification::factory()->for($user)->create([
            'status' => TravelerVerification::STATUS_PENDING,
            'contact_phone' => '+16045550188',
        ]);

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => ! str_contains($request['text'], '+16045550188'));
    }

    public function test_cancelverification_multiple_candidates_message_never_contains_the_contact_phone(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        TravelerVerification::factory()->for($user)->create([
            'status' => TravelerVerification::STATUS_PENDING,
            'contact_phone' => '+16045550188',
        ]);
        TravelerVerification::factory()->approved()->for($user)->create([
            'contact_phone' => '+16045550199',
        ]);

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => ! str_contains($request['text'], '+16045550188')
            && ! str_contains($request['text'], '+16045550199'));
    }

    // -----------------------------------------------------------------
    // Advertisement is never touched by this command
    // -----------------------------------------------------------------

    public function test_cancelverification_never_creates_or_modifies_an_advertisement(): void
    {
        Http::fake();
        $user = $this->linkedUser();
        TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);

        $this->handler()->cancel(12345, 555);

        $this->assertSame(0, Advertisement::query()->count());
    }
}
