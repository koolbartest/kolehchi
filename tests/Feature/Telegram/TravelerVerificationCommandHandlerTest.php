<?php

namespace Tests\Feature\Telegram;

use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\Commands\TravelerVerificationCommandHandler;
use App\Services\Telegram\TravelerVerificationDraftStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11D-2 — conversation-skeleton coverage only, mirroring
 * PostAdvertisementCommandHandlerTest's shape. `/confirmverification` is
 * intentionally not wired to TravelerVerificationService::register() yet
 * (Slice 11D-3's responsibility), so no test here expects a
 * TravelerVerification row to ever be created. Cross-draft mutual
 * exclusion (Advertisement vs Registered Traveler) is covered separately
 * in TelegramCommandRouterTest, since that invariant is enforced by the
 * router, not this handler (see this handler's class docblock).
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

    public function test_cancelverification_with_no_active_draft_sends_a_safe_message(): void
    {
        Http::fake();

        $this->handler()->cancel(12345, 555);

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_no_active_draft'));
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

    public function test_cancelverification_never_touches_an_existing_pending_database_record(): void
    {
        Http::fake();
        $user = $this->linkedUser(555);
        $existing = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);

        $this->handler()->cancel(12345, 555);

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
}
