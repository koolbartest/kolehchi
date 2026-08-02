<?php

namespace App\Services\Telegram;

use App\Services\Telegram\Commands\BrowseAdvertisementsCommandHandler;
use App\Services\Telegram\Commands\CancelAdvertisementCommandHandler;
use App\Services\Telegram\Commands\EditAdvertisementCommandHandler;
use App\Services\Telegram\Commands\MyStatusCommandHandler;
use App\Services\Telegram\Commands\PostAdvertisementCommandHandler;
use App\Services\Telegram\Commands\StaffModerationCommandHandler;
use App\Services\Telegram\Commands\StartCommandHandler;
use App\Services\Telegram\Commands\TravelerVerificationCommandHandler;
use Illuminate\Support\Str;

/**
 * Phase 2 Slice 11A — single dispatch point translating a raw Telegram
 * Update payload into a call on the matching Command handler. Slice
 * 11B-11F add more branches here (and their own handler classes under
 * App\Services\Telegram\Commands) without touching the webhook controller,
 * the idempotency ledger, or ProcessTelegramUpdateJob.
 *
 * Phase 2 Slice 11B — added `/browse` and `/mystatus`, both read-only.
 *
 * Phase 2 Slice 11C-B-1 — added `/post` and `/cancel`, plus a fallback:
 * any plain-text message (not starting with `/`) that doesn't match a
 * known command is routed to PostAdvertisementCommandHandler::
 * handleStepInput(), which itself no-ops when the sender has no active
 * draft. This is dispatch/routing only — the handler decides everything
 * else.
 *
 * Phase 2 Slice 11C-B-2 — added `/confirm`, routed to
 * PostAdvertisementCommandHandler::confirm() — the only path that ever
 * calls AdvertisementService::create() from Telegram.
 *
 * Phase 2 Slice 11D-1 — replaced the `Str::startsWith($text, '/xxx')`
 * matching used through Slice 11C with an exact match on the command word
 * (the text up to the first space). `Str::startsWith()` treated any longer
 * command sharing a known prefix as that known command — e.g. a future
 * `/cancelverification` would have matched the `/cancel` branch below and
 * silently discarded an Advertisement draft instead of doing what
 * `/cancelverification` is actually meant to do. Splitting the raw text
 * into a command word + argument up front (parseCommand()) and matching
 * the word exactly removes that entire class of collision before Slice
 * 11D-2 adds any Registered Traveler command. This refactor changes no
 * user-visible behavior for any command handled today: every existing
 * command is always followed by either nothing or a single space then its
 * argument, which is exactly what parseCommand() reproduces (see its
 * docblock for the one deliberate behavior change — an argument glued
 * directly onto a command word with no space, e.g. `/starttoken`, no
 * longer matches `/start`, since Telegram itself never sends deep-link
 * payloads that way).
 *
 * Phase 2 Slice 11D-2 — added `/verify` (start), `/cancelverification`
 * (discard the draft only — see TravelerVerificationCommandHandler's
 * docblock) and `/verificationstatus` (a plain alias dispatching to the
 * exact same MyStatusCommandHandler::handle() as `/mystatus` — no separate
 * handler, no duplicated query logic).
 *
 * This is also where the "only one draft — Advertisement or Registered
 * Traveler — may be active per telegram_user_id at a time" invariant now
 * lives, in startAdvertisementDraft()/startVerificationDraft() and
 * routeStepInput() below. It is deliberately kept here rather than inside
 * either PostAdvertisementCommandHandler or
 * TravelerVerificationCommandHandler: neither handler is allowed to know
 * the other exists (no cross-import between the two Advertisement/
 * Registered Traveler command handlers, ever), so the one place that
 * legitimately needs to see both AdvertisementDraftStore and
 * TravelerVerificationDraftStore at once is this router, whose entire job
 * is already cross-cutting dispatch. Checking "is the other store's draft
 * active" is a single Cache::get() before delegating — not a business
 * rule, and not a duplication of anything either handler already does
 * internally (each still independently resolves the actor and checks only
 * its own store, exactly as before).
 *
 * Phase 16E — added `/editads`, `/editad`, `/confirmedit`, and `/abortedit`,
 * the owner-only Advertisement editing flow, routed to
 * EditAdvertisementCommandHandler. `/editad` carries $argument through
 * unparsed (same convention as `/canceladvertisement`). Because
 * EditAdvertisementCommandHandler's session, like the two existing drafts,
 * also consumes plain-text step input, it joins the exact same three-way
 * mutual-exclusion invariant this router already enforces for the other
 * two: startEditSession() below refuses to start an edit session while
 * either other draft type is active, startAdvertisementDraft()/
 * startVerificationDraft() are extended to refuse starting *their* draft
 * while an edit session is active, and routeStepInput() gains a third
 * Cache::get() check. At most one of the three is ever active per
 * telegram_user_id at a time.
 *
 * Phase 2 Slice 11D-3 — added `/confirmverification`, routed to
 * TravelerVerificationCommandHandler::confirm() — the only path that ever
 * calls TravelerVerificationService::register() from Telegram.
 *
 * Phase 2 Slice 11D-4 — `/cancelverification` now also receives $argument
 * (previously discarded): an optional numeric id, e.g.
 * `/cancelverification 42`, letting TravelerVerificationCommandHandler::
 * cancel() target one specific already-submitted request when the caller
 * has more than one cancelable. Still pure routing — the router does not
 * interpret $argument itself.
 *
 * Phase 2 Slice 11F-1 — added `/pendingads` and `/pendingverifications`,
 * routed to StaffModerationCommandHandler. Both are read-only and, like
 * `/browse`/`/mystatus`, take no argument — any trailing text is discarded
 * by not being passed through, exactly as for those two commands.
 * Staff-only authorization is decided entirely inside the handler (via the
 * same `viewAnyStatus` Policy ability the website admin panel already
 * gates on), never here — this router only ever decides which handler
 * method a command word maps to.
 *
 * Phase 2 Slice 11F-2 — added `/staffapprovead` and `/staffrejectad`, both
 * routed with $argument passed through unparsed (same as
 * `/cancelverification`) — StaffModerationCommandHandler alone decides how
 * to split "<id> [reason]" apart; this router still only maps a command
 * word to a handler method.
 *
 * Phase 2 Slice 11F-3 — added `/staffapproveverification` and
 * `/staffrejectverification`, the Registered Traveler counterpart of
 * `/staffapprovead`/`/staffrejectad` above; same $argument pass-through,
 * same "router does not interpret it" rule.
 *
 * Phase 16D — added `/myads`, `/canceladvertisement`, `/confirmcancel`, and
 * `/abortcancel`, the owner-only Advertisement cancellation flow — all four
 * routed to CancelAdvertisementCommandHandler, with `/canceladvertisement`
 * passing $argument through unparsed (same convention as
 * `/cancelverification`/`/staffapprovead`) and the other three taking none.
 * Deliberately not folded into the AdvertisementDraftStore mutual-exclusion
 * invariant above (startAdvertisementDraft()/startVerificationDraft()/
 * routeStepInput()) — a pending cancellation confirmation is tracked in its
 * own separate AdvertisementCancellationStore, not a draft, and this flow
 * is entirely slash-command-driven (never falls through to
 * routeStepInput()'s plain-text handling), so it cannot collide with either
 * existing draft type.
 */
class TelegramCommandRouter
{
    public function __construct(
        private readonly StartCommandHandler $startHandler,
        private readonly BrowseAdvertisementsCommandHandler $browseHandler,
        private readonly MyStatusCommandHandler $myStatusHandler,
        private readonly PostAdvertisementCommandHandler $postAdvertisementHandler,
        private readonly CancelAdvertisementCommandHandler $cancelAdvertisementHandler,
        private readonly EditAdvertisementCommandHandler $editAdvertisementHandler,
        private readonly TravelerVerificationCommandHandler $verificationHandler,
        private readonly StaffModerationCommandHandler $staffModerationHandler,
        private readonly AdvertisementDraftStore $advertisementDrafts,
        private readonly AdvertisementEditStore $editSessions,
        private readonly TravelerVerificationDraftStore $verificationDrafts,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function handle(array $update): void
    {
        $message = $update['message'] ?? null;

        if (! is_array($message)) {
            return;
        }

        $text = isset($message['text']) ? trim((string) $message['text']) : '';
        $chatId = $message['chat']['id'] ?? null;
        $telegramUserId = $message['from']['id'] ?? null;

        if ($text === '' || $chatId === null || $telegramUserId === null) {
            return;
        }

        $telegramUsername = $message['from']['username'] ?? null;
        $chatId = (int) $chatId;
        $telegramUserId = (int) $telegramUserId;

        [$commandWord, $argument] = $this->parseCommand($text);

        match ($commandWord) {
            '/start' => $this->startHandler->handle($chatId, $telegramUserId, $telegramUsername, $argument),
            '/browse' => $this->browseHandler->handle($chatId),
            '/mystatus' => $this->myStatusHandler->handle($chatId, $telegramUserId),
            '/verificationstatus' => $this->myStatusHandler->handle($chatId, $telegramUserId),
            '/post' => $this->startAdvertisementDraft($chatId, $telegramUserId),
            '/cancel' => $this->postAdvertisementHandler->cancel($chatId, $telegramUserId),
            '/confirm' => $this->postAdvertisementHandler->confirm($chatId, $telegramUserId),
            '/myads' => $this->cancelAdvertisementHandler->list($chatId, $telegramUserId),
            '/canceladvertisement' => $this->cancelAdvertisementHandler->request($chatId, $telegramUserId, $argument),
            '/confirmcancel' => $this->cancelAdvertisementHandler->confirm($chatId, $telegramUserId),
            '/abortcancel' => $this->cancelAdvertisementHandler->abort($chatId, $telegramUserId),
            '/editads' => $this->editAdvertisementHandler->list($chatId, $telegramUserId),
            '/editad' => $this->startEditSession($chatId, $telegramUserId, $argument),
            '/confirmedit' => $this->editAdvertisementHandler->confirm($chatId, $telegramUserId),
            '/abortedit' => $this->editAdvertisementHandler->abort($chatId, $telegramUserId),
            '/verify' => $this->startVerificationDraft($chatId, $telegramUserId),
            '/cancelverification' => $this->verificationHandler->cancel($chatId, $telegramUserId, $argument),
            '/confirmverification' => $this->verificationHandler->confirm($chatId, $telegramUserId),
            '/pendingads' => $this->staffModerationHandler->pendingAdvertisements($chatId, $telegramUserId),
            '/pendingverifications' => $this->staffModerationHandler->pendingTravelerVerifications($chatId, $telegramUserId),
            '/staffapprovead' => $this->staffModerationHandler->approveAdvertisement($chatId, $telegramUserId, $argument),
            '/staffrejectad' => $this->staffModerationHandler->rejectAdvertisement($chatId, $telegramUserId, $argument),
            '/staffapproveverification' => $this->staffModerationHandler->approveVerification($chatId, $telegramUserId, $argument),
            '/staffrejectverification' => $this->staffModerationHandler->rejectVerification($chatId, $telegramUserId, $argument),
            default => Str::startsWith($text, '/') ? null : $this->routeStepInput($chatId, $telegramUserId, $text),
        };
    }

    /**
     * Gate before PostAdvertisementCommandHandler::start(): refuses to even
     * call it while a Registered Traveler draft or an Advertisement edit
     * session is active for this telegram_user_id. PostAdvertisementCommandHandler
     * is not told why — it simply isn't invoked.
     */
    private function startAdvertisementDraft(int $chatId, int $telegramUserId): void
    {
        if ($this->verificationDrafts->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.post_blocked_by_verify_draft'));

            return;
        }

        if ($this->editSessions->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.post_blocked_by_edit_draft'));

            return;
        }

        $this->postAdvertisementHandler->start($chatId, $telegramUserId);
    }

    /**
     * Symmetric gate before TravelerVerificationCommandHandler::start().
     */
    private function startVerificationDraft(int $chatId, int $telegramUserId): void
    {
        if ($this->advertisementDrafts->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_blocked_by_ad_draft'));

            return;
        }

        if ($this->editSessions->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_blocked_by_edit_draft'));

            return;
        }

        $this->verificationHandler->start($chatId, $telegramUserId);
    }

    /**
     * Symmetric gate before EditAdvertisementCommandHandler::start() — see
     * the class docblock's Phase 16E note for the three-way invariant this
     * completes.
     */
    private function startEditSession(int $chatId, int $telegramUserId, string $argument): void
    {
        if ($this->advertisementDrafts->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.edit_blocked_by_ad_draft'));

            return;
        }

        if ($this->verificationDrafts->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.edit_blocked_by_verify_draft'));

            return;
        }

        $this->editAdvertisementHandler->start($chatId, $telegramUserId, $argument);
    }

    /**
     * Splits raw message text into [command word, argument]. The command
     * word is everything up to the first space (or the whole text if there
     * is no space), matched exactly by handle() above — never as a prefix.
     * The argument is whatever follows the first space, trimmed; absent a
     * space, the argument is always '' (a payload glued directly onto the
     * command word, e.g. `/starttoken`, is deliberately not split apart —
     * Telegram always sends `/start <payload>` with a separating space for
     * a real deep link, so this only affects malformed input, which now
     * falls through as an unrecognized command instead of being
     * misinterpreted as `/start` with a payload).
     *
     * @return array{0: string, 1: string}
     */
    private function parseCommand(string $text): array
    {
        $spacePos = strpos($text, ' ');

        if ($spacePos === false) {
            return [$text, ''];
        }

        return [substr($text, 0, $spacePos), trim(substr($text, $spacePos + 1))];
    }

    /**
     * Fallback for any plain-text (non-`/…`) message that didn't match a
     * known command word above — routed to whichever conversation is
     * currently in progress. Checks AdvertisementDraftStore then
     * TravelerVerificationDraftStore (cheap Cache::get() reads) purely to
     * pick which handler's handleStepInput() to call; the invariant
     * enforced in startAdvertisementDraft()/startVerificationDraft() above
     * means at most one of the two is ever non-null, so this order is not
     * a priority rule, just a deterministic check order. Neither handler
     * is called when no draft of either kind exists, preserving Slice
     * 11C-B-1's exact silent no-op behavior.
     */
    private function routeStepInput(int $chatId, int $telegramUserId, string $text): void
    {
        if ($this->advertisementDrafts->get($telegramUserId) !== null) {
            $this->postAdvertisementHandler->handleStepInput($chatId, $telegramUserId, $text);

            return;
        }

        if ($this->editSessions->get($telegramUserId) !== null) {
            $this->editAdvertisementHandler->handleStepInput($chatId, $telegramUserId, $text);

            return;
        }

        if ($this->verificationDrafts->get($telegramUserId) !== null) {
            $this->verificationHandler->handleStepInput($chatId, $telegramUserId, $text);
        }
    }
}
