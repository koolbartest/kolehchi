<?php

namespace Tests\Feature\Telegram;

use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\AdvertisementDraftStore;
use App\Services\Telegram\TelegramCommandRouter;
use App\Services\Telegram\TelegramLinkService;
use App\Services\Telegram\TravelerVerificationDraftStore;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 Slice 11D-1 — dedicated coverage for TelegramCommandRouter's
 * dispatch logic itself (command word + argument parsing, exact matching),
 * as opposed to each handler's own business logic (already covered by its
 * own Feature test). Exercises the router end-to-end with real handlers
 * (same style as the rest of this suite — Http::fake() + assertions on the
 * outgoing chat message / DB / cache state), not mocks, so a regression in
 * wiring is caught the same way a regression in a handler would be.
 *
 * Phase 2 Slice 11D-2 — added `/verify`, `/cancelverification`,
 * `/verificationstatus`, and the cross-draft mutual-exclusion invariant
 * (startAdvertisementDraft()/startVerificationDraft()/routeStepInput() in
 * the router — see its class docblock for why that logic lives here and
 * not inside either command handler).
 *
 * Phase 2 Slice 11D-4 — `/cancelverification` now also cancels an
 * already-submitted request when no draft is active (previously it only
 * ever discarded a draft); the router's own responsibility is unchanged —
 * it still just passes $argument through, verified below.
 */
class TelegramCommandRouterTest extends TestCase
{
    use RefreshDatabase;

    private function router(): TelegramCommandRouter
    {
        return app(TelegramCommandRouter::class);
    }

    private function drafts(): AdvertisementDraftStore
    {
        return app(AdvertisementDraftStore::class);
    }

    private function verificationDrafts(): TravelerVerificationDraftStore
    {
        return app(TravelerVerificationDraftStore::class);
    }

    private function update(int $chatId, int $telegramUserId, string $text, ?string $username = 'tester'): array
    {
        return [
            'message' => [
                'message_id' => 1,
                'chat' => ['id' => $chatId],
                'from' => ['id' => $telegramUserId, 'username' => $username],
                'text' => $text,
            ],
        ];
    }

    private function linkedUser(int $telegramUserId): User
    {
        $user = User::factory()->create();
        $user->telegram_user_id = $telegramUserId;
        $user->save();

        return $user;
    }

    // -----------------------------------------------------------------
    // Command word + argument parsing
    // -----------------------------------------------------------------

    public function test_start_without_argument_sends_no_token_instructions(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/start'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.start_no_token'));
    }

    public function test_start_with_argument_separated_by_space_links_the_account(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $token = app(TelegramLinkService::class)->generateLinkToken($user);

        $this->router()->handle($this->update(1, 100, "/start {$token}"));

        $this->assertSame(100, $user->fresh()->telegram_user_id);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.link_success'));
    }

    public function test_start_with_extra_whitespace_before_argument_is_trimmed(): void
    {
        Http::fake();
        $user = User::factory()->create();
        $token = app(TelegramLinkService::class)->generateLinkToken($user);

        $this->router()->handle($this->update(1, 100, "/start   {$token}"));

        $this->assertSame(100, $user->fresh()->telegram_user_id);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.link_success'));
    }

    /**
     * Deliberate behavior change from Slice 11C (documented in the router's
     * class docblock): a payload glued directly onto the command word with
     * no separating space is no longer treated as `/start` at all — it is
     * simply an unrecognized command word. Telegram itself never sends a
     * deep-link payload this way.
     */
    public function test_payload_glued_directly_onto_start_is_not_treated_as_start(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/starttoken'));

        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Exact matching — no more prefix collisions
    // -----------------------------------------------------------------

    /**
     * Before Slice 11D-1, Str::startsWith($text, '/cancel') meant any
     * command sharing that prefix would have wrongly triggered
     * PostAdvertisementCommandHandler::cancel() and silently discarded an
     * unrelated draft. `/cancelverification` is now a real, distinct
     * command (Slice 11D-2) routed to TravelerVerificationCommandHandler,
     * so it is covered by test_cancelverification_dispatches_to_the_
     * traveler_verification_handler_not_the_advertisement_one() below.
     * This test keeps proving the general collision-safety guarantee with
     * a command word that is still genuinely unrecognized.
     */
    public function test_unrecognized_command_sharing_a_known_prefix_does_not_match_that_command(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $this->linkedUser($telegramUserId);
        $this->drafts()->put($telegramUserId, ['step' => 'title', 'data' => ['type' => 'cargo']]);

        $this->router()->handle($this->update(1, $telegramUserId, '/cancelx'));

        Http::assertNothingSent();
        $this->assertNotNull($this->drafts()->get($telegramUserId));
    }

    public function test_unknown_command_is_silently_ignored(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/foobar'));

        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Every existing command word still dispatches to its handler
    // -----------------------------------------------------------------

    public function test_browse_dispatches_to_browse_handler(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/browse'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.browse_empty'));
    }

    public function test_mystatus_dispatches_to_my_status_handler(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/mystatus'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.mystatus_empty'));
    }

    public function test_post_dispatches_to_post_advertisement_handler_start(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/post'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_prompt_type'));
        $this->assertNotNull($this->drafts()->get(100));
    }

    public function test_cancel_dispatches_to_post_advertisement_handler_cancel(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $this->linkedUser($telegramUserId);
        $this->drafts()->put($telegramUserId, ['step' => 'title', 'data' => ['type' => 'cargo']]);

        $this->router()->handle($this->update(1, $telegramUserId, '/cancel'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_cancelled'));
        $this->assertNull($this->drafts()->get($telegramUserId));
    }

    public function test_confirm_dispatches_to_post_advertisement_handler_confirm(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/confirm'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_no_active_draft'));
    }

    // -----------------------------------------------------------------
    // Plain-text fallback
    // -----------------------------------------------------------------

    public function test_plain_text_with_an_active_draft_is_routed_as_step_input(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $this->linkedUser($telegramUserId);
        $this->drafts()->put($telegramUserId, ['step' => 'title', 'data' => []]);

        $this->router()->handle($this->update(1, $telegramUserId, 'My advertisement title'));

        $draft = $this->drafts()->get($telegramUserId);
        $this->assertSame('My advertisement title', $draft['data']['title']);
    }

    public function test_plain_text_with_no_active_draft_is_a_silent_no_op(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, 'hello'));

        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Slice 11D-2 — Registered Traveler commands
    // -----------------------------------------------------------------

    public function test_verify_dispatches_to_traveler_verification_handler_start(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/verify'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_prompt_origin_country'));
        $this->assertNotNull($this->verificationDrafts()->get(100));
    }

    public function test_cancelverification_dispatches_to_the_traveler_verification_handler_not_the_advertisement_one(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $this->linkedUser($telegramUserId);
        $this->drafts()->put($telegramUserId, ['step' => 'title', 'data' => ['type' => 'cargo']]);

        $this->router()->handle($this->update(1, $telegramUserId, '/cancelverification'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_nothing_to_cancel'));
        $this->assertNotNull($this->drafts()->get($telegramUserId));
    }

    public function test_cancelverification_argument_is_passed_through_to_cancel_a_specific_request(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $user = $this->linkedUser($telegramUserId);
        $verification = TravelerVerification::factory()->for($user)->create(['status' => TravelerVerification::STATUS_PENDING]);

        $this->router()->handle($this->update(1, $telegramUserId, "/cancelverification {$verification->id}"));

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $verification->fresh()->status);
        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancel_success', ['id' => $verification->id]));
    }

    public function test_cancelverification_clears_a_verification_draft(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $this->linkedUser($telegramUserId);
        $this->verificationDrafts()->put($telegramUserId, ['step' => 'origin_country', 'data' => []]);

        $this->router()->handle($this->update(1, $telegramUserId, '/cancelverification'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_cancelled'));
        $this->assertNull($this->verificationDrafts()->get($telegramUserId));
    }

    public function test_confirmverification_dispatches_to_traveler_verification_handler_confirm(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/confirmverification'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_no_active_draft'));
    }

    public function test_verificationstatus_is_an_exact_alias_of_mystatus(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/verificationstatus'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.mystatus_empty'));
    }

    // -----------------------------------------------------------------
    // Only one draft — of either kind — active per telegram_user_id
    // -----------------------------------------------------------------

    public function test_verify_is_blocked_while_an_advertisement_draft_is_active(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $this->linkedUser($telegramUserId);
        $this->drafts()->put($telegramUserId, ['step' => 'title', 'data' => ['type' => 'cargo']]);

        $this->router()->handle($this->update(1, $telegramUserId, '/verify'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.verify_blocked_by_ad_draft'));
        $this->assertNull($this->verificationDrafts()->get($telegramUserId));
    }

    public function test_post_is_blocked_while_a_verification_draft_is_active(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $this->linkedUser($telegramUserId);
        $this->verificationDrafts()->put($telegramUserId, ['step' => 'origin_country', 'data' => []]);

        $this->router()->handle($this->update(1, $telegramUserId, '/post'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.post_blocked_by_verify_draft'));
        $this->assertNull($this->drafts()->get($telegramUserId));
    }

    public function test_plain_text_with_an_active_verification_draft_is_routed_as_verification_step_input(): void
    {
        Http::fake();
        $telegramUserId = 100;
        $this->linkedUser($telegramUserId);
        $this->verificationDrafts()->put($telegramUserId, ['step' => 'origin_city', 'data' => ['origin_country' => null]]);

        $this->router()->handle($this->update(1, $telegramUserId, 'Vancouver'));

        $draft = $this->verificationDrafts()->get($telegramUserId);
        $this->assertSame('Vancouver', $draft['data']['origin_city']);
    }

    // -----------------------------------------------------------------
    // Slice 11F-1 — Staff moderation queue commands. Handler-level
    // authorization/content coverage lives in
    // tests/Feature/Telegram/StaffModerationCommandHandlerTest.php; these
    // only confirm the router's own wiring: command word -> handler method,
    // and that trailing argument text (never read by either method) is
    // safely ignored rather than crashing or being misrouted.
    // -----------------------------------------------------------------

    public function test_pendingads_dispatches_to_staff_moderation_handler(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/pendingads'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_pendingverifications_dispatches_to_staff_moderation_handler(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/pendingverifications'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_pendingads_trailing_argument_is_ignored_not_misrouted(): void
    {
        Http::fake();
        $this->seed(RoleSeeder::class);
        $user = $this->linkedUser(100);
        $user->assignRole('user');

        $this->router()->handle($this->update(1, 100, '/pendingads some garbage argument'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.staff_not_authorized'));
    }

    /**
     * Regression check: adding /pendingads and /pendingverifications must
     * not disturb any previously existing command's routing.
     */
    public function test_existing_commands_still_dispatch_correctly_after_adding_staff_commands(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/mystatus'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.mystatus_empty'));
    }

    // -----------------------------------------------------------------
    // Slice 11F-2 — Staff advertisement moderation action commands.
    // Handler-level authorization/transition/publication coverage lives in
    // tests/Feature/Telegram/StaffModerationCommandHandlerTest.php; these
    // only confirm the router passes the raw argument ("<id> [reason]")
    // through unparsed, exactly like /cancelverification already does.
    // -----------------------------------------------------------------

    public function test_staffapprovead_dispatches_to_staff_moderation_handler_with_the_argument(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/staffapprovead 999'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_staffrejectad_dispatches_to_staff_moderation_handler_with_the_argument(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/staffrejectad 999 Not eligible for this route'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_existing_commands_still_dispatch_correctly_after_adding_staff_moderation_action_commands(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/browse'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.browse_empty'));
    }

    // -----------------------------------------------------------------
    // Slice 11F-3 — Staff traveler verification moderation action
    // commands. Handler-level coverage lives in
    // tests/Feature/Telegram/StaffModerationCommandHandlerTest.php; these
    // only confirm the router passes the raw argument through unparsed.
    // -----------------------------------------------------------------

    public function test_staffapproveverification_dispatches_to_staff_moderation_handler_with_the_argument(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/staffapproveverification 999'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_staffrejectverification_dispatches_to_staff_moderation_handler_with_the_argument(): void
    {
        Http::fake();

        $this->router()->handle($this->update(1, 100, '/staffrejectverification 999 Documents unclear'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.not_linked'));
    }

    public function test_existing_commands_still_dispatch_correctly_after_adding_verification_moderation_action_commands(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/mystatus'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.mystatus_empty'));
    }

    // -----------------------------------------------------------------
    // Phase 16D — Advertisement cancellation command routing
    // -----------------------------------------------------------------

    public function test_myads_dispatches_to_cancel_advertisement_handler_list(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/myads'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.myads_empty'));
    }

    public function test_canceladvertisement_argument_is_passed_through(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/canceladvertisement not-a-number'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_invalid_id'));
    }

    public function test_confirmcancel_dispatches_to_cancel_advertisement_handler_confirm(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/confirmcancel'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_nothing_pending'));
    }

    public function test_abortcancel_dispatches_to_cancel_advertisement_handler_abort(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/abortcancel'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.cancel_nothing_pending'));
    }

    public function test_existing_commands_still_dispatch_correctly_after_adding_cancellation_commands(): void
    {
        Http::fake();
        $this->linkedUser(100);

        $this->router()->handle($this->update(1, 100, '/mystatus'));

        Http::assertSent(fn ($request) => $request['text'] === __('telegram.mystatus_empty'));
    }
}
