<?php

namespace App\Services\Telegram\Commands;

use App\Http\Resources\TravelerVerificationResource;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TravelerVerificationDraftStore;
use App\Services\TravelerVerificationQueryService;
use App\Services\TravelerVerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Phase 2 Slice 11D-2 — text-only conversation skeleton for creating a
 * TravelerVerification (Registered Traveler) request via Telegram, mirroring
 * App\Services\Telegram\Commands\PostAdvertisementCommandHandler's shape and
 * every one of its documented decisions (re-resolve the actor on every
 * step, '-' as the one reserved skip token, shape-only per-step validation
 * copied verbatim from the existing rule set, no business logic decided
 * here). Collects exactly TravelerVerification::MATERIAL_FIELDS minus
 * `advertisement_id` — deliberately never collected from Telegram (explicit
 * product decision: linking a request to one of the user's own advertisements
 * requires a real dropdown of that user's eligible advertisements, which a
 * plain-text chat conversation cannot offer safely; the field stays
 * nullable in the database and this handler always omits it, so no
 * Advertisement is ever read, linked, approved, or otherwise touched by
 * this flow). No passport/ID/ticket/document field exists on
 * TravelerVerification::MATERIAL_FIELDS at all, and none is added here;
 * `contact_phone` is the one field a caller types directly into the chat,
 * same as they would type it into the website form.
 *
 * Phase 2 Slice 11D-3 — `/confirmverification` is now wired to
 * TravelerVerificationService::register() — the only place this class ever
 * calls it, mirroring PostAdvertisementCommandHandler::confirm()'s exact
 * shape (Cache::lock() to serialize concurrent/duplicate attempts, actor
 * re-resolved fresh at confirm time, not cached in the draft). No status,
 * ownership, or eligibility decision is made here: register() alone
 * decides status (always `pending`, forceFill'd inside the service — never
 * settable through $draft['data']) and alone throws AuthorizationException
 * when the actor isn't allowed to create one. This class only maps that
 * exception (and the theoretical RuntimeException from
 * guardAdvertisementReference(), which this flow can never actually
 * trigger since `advertisement_id` is never present in $draft['data'] —
 * see the class docblock above) to a safe chat message.
 *
 * Product decision (explicit, approved, not inferred): if the actor
 * already has a pending or approved TravelerVerification, register() is
 * still called and still succeeds, creating a second, independent record —
 * TravelerVerificationService::register() has never enforced "one pending
 * request at a time" for any caller (Website, API, or now Telegram), and
 * this slice deliberately does not add that rule here or anywhere else, to
 * keep all three entry points identical.
 *
 * Draft retention on rejection mirrors PostAdvertisementCommandHandler
 * exactly: AuthorizationException and RuntimeException both keep the
 * draft (the actor can fix the issue and retry `/confirmverification`
 * without re-typing everything); the Telegram account becoming unlinked is
 * the one case that always clears the draft immediately, for the same
 * reason documented there — a draft keyed only by telegram_user_id must
 * never survive to be submitted under a different platform User after a
 * relink.
 *
 * Phase 2 Slice 11D-4 — `/cancelverification` now does one of two things,
 * never both: if a draft is active, it is discarded (unchanged from Slice
 * 11D-2 — an active draft always wins over any $argument, since discarding
 * an unfinished conversation is the more specific, more recent intent).
 * Only when no draft is active does it fall through to cancelling an
 * already-submitted pending/approved TravelerVerification, via
 * TravelerVerificationService::cancel() — the only status-transition path,
 * exactly like register(). Ownership is enforced the same explicit way
 * MyStatusCommandHandler enforces it for reads: every lookup goes through
 * TravelerVerificationQueryService::query($actor, ['user_id' => $actor->id]),
 * so a staff Telegram account can never see or cancel anyone else's
 * record here, regardless of what TravelerVerificationPolicy::
 * viewAnyStatus() would otherwise allow. A record that doesn't exist and a
 * record that exists but belongs to someone else produce the exact same
 * "not found" message — never distinguished — so `/cancelverification 42`
 * cannot be used to enumerate other users' request ids.
 *
 * Cache::lock() (same telegram_verify_cancel: prefix pattern as
 * telegram_verify_confirm:) serializes concurrent/duplicate
 * `/cancelverification` attempts. Cancellation is naturally idempotent on
 * top of that: TravelerVerificationService::cancel() only ever succeeds
 * from pending/approved, so a record already cancelled (by an earlier
 * successful call, or already rejected/expired for unrelated reasons)
 * simply throws RuntimeException on a repeat attempt, mapped here to a
 * safe "cannot be cancelled" message — no double transition, no duplicate
 * audit trail beyond what the lock already prevents.
 *
 * This class knows nothing about Advertisement/AdvertisementDraftStore and
 * never will — the "only one draft of either kind per telegram_user_id"
 * invariant is a cross-cutting routing concern owned entirely by
 * TelegramCommandRouter (see its docblock), not duplicated here. start()
 * assumes that gate has already passed by the time it runs.
 */
class TravelerVerificationCommandHandler
{
    /**
     * Ordered conversation steps — TravelerVerification::MATERIAL_FIELDS
     * minus `advertisement_id` (see class docblock). `flight_date` is the
     * only required step, matching
     * TravelerVerificationController::materialFieldRules() exactly.
     */
    private const STEPS = [
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'flight_date',
        'contact_phone',
        'notes',
        'confirm',
    ];

    private const REQUIRED_STEPS = ['flight_date'];

    private const LOCK_TTL_SECONDS = 15;

    public function __construct(
        private readonly TravelerVerificationDraftStore $drafts,
        private readonly TelegramActorResolver $actorResolver,
        private readonly TelegramClient $telegram,
        private readonly TravelerVerificationService $travelerVerificationService,
        private readonly TravelerVerificationQueryService $travelerVerifications,
    ) {
    }

    public function start(int $chatId, int $telegramUserId): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        if ($this->drafts->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_draft_already_active'));

            return;
        }

        $this->drafts->put($telegramUserId, ['step' => 'origin_country', 'data' => []]);

        $this->telegram->sendMessage($chatId, __('telegram.verify_prompt_origin_country'));
    }

    /**
     * See the class docblock (Slice 11D-4) for the full draft-vs-database
     * decision and the ownership/idempotency guarantees below.
     */
    public function cancel(int $chatId, int $telegramUserId, string $argument = ''): void
    {
        if ($this->drafts->get($telegramUserId) !== null) {
            $this->drafts->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.verify_cancelled'));

            return;
        }

        $lock = Cache::lock("telegram_verify_cancel:{$telegramUserId}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId, $argument) {
            $this->processDatabaseCancel($chatId, $telegramUserId, $argument);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_cancel_in_progress'));
        }
    }

    private function processDatabaseCancel(int $chatId, int $telegramUserId, string $argument): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        if ($argument !== '') {
            $this->cancelSpecificRequest($chatId, $actor, $argument);

            return;
        }

        $candidates = $this->travelerVerifications
            ->query($actor, ['user_id' => $actor->id])
            ->get()
            ->filter(fn (TravelerVerification $verification) => $verification->isPending() || $verification->isApproved());

        if ($candidates->isEmpty()) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_nothing_to_cancel'));

            return;
        }

        if ($candidates->count() > 1) {
            $this->telegram->sendMessage($chatId, $this->multipleCandidatesMessage($candidates));

            return;
        }

        $this->finalizeCancellation($chatId, $actor, $candidates->first());
    }

    /**
     * $argument must be a plain non-negative integer id. A non-numeric
     * argument, an id that doesn't exist, and an id that exists but
     * belongs to a different user all produce the exact same "not found"
     * message (see class docblock — never distinguished, to avoid
     * confirming another user's request id exists).
     */
    private function cancelSpecificRequest(int $chatId, User $actor, string $argument): void
    {
        if (! ctype_digit($argument)) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_cancel_not_found'));

            return;
        }

        $verification = $this->travelerVerifications
            ->query($actor, ['user_id' => $actor->id])
            ->find((int) $argument);

        if (! $verification) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_cancel_not_found'));

            return;
        }

        $this->finalizeCancellation($chatId, $actor, $verification);
    }

    /**
     * The only place TravelerVerificationService::cancel() is ever called
     * from Telegram — the only status transition this class ever triggers.
     */
    private function finalizeCancellation(int $chatId, User $actor, TravelerVerification $verification): void
    {
        try {
            $this->travelerVerificationService->cancel($actor, $verification);
        } catch (AuthorizationException $e) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_not_authorized'));

            return;
        } catch (RuntimeException $e) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_cancel_not_cancelable'));

            return;
        }

        $this->telegram->sendMessage($chatId, __('telegram.verify_cancel_success', ['id' => $verification->id]));
    }

    /**
     * Rendered through TravelerVerificationResource — the same whitelist
     * MyStatusCommandHandler already relies on — so contact_phone can
     * never appear here either.
     *
     * @param  Collection<int, TravelerVerification>  $candidates
     */
    private function multipleCandidatesMessage(Collection $candidates): string
    {
        $lines = [__('telegram.verify_cancel_multiple')];

        foreach ($candidates as $verification) {
            $resolved = (new TravelerVerificationResource($verification))->resolve();

            $lines[] = __('telegram.verify_cancel_candidate_line', [
                'id' => $resolved['id'],
                'status' => $resolved['status'],
                'origin' => $resolved['origin']['city'] ?? '-',
                'destination' => $resolved['destination']['city'] ?? '-',
                'date' => $resolved['flight_date'] ?? '-',
            ]);
        }

        $lines[] = __('telegram.verify_cancel_multiple_footer');

        return implode("\n", $lines);
    }

    /**
     * Phase 2 Slice 11D-3 — the only place
     * TravelerVerificationService::register() is ever called from
     * Telegram. Cache::lock() serializes concurrent/duplicate
     * `/confirmverification` attempts for the same telegram_user_id: the
     * first attempt clears the draft before releasing the lock, so a
     * second attempt (a genuine double-tap, or a retried Telegram update
     * with a different update_id — the same-update_id case is already
     * deduped upstream at the webhook layer) finds no draft and safely
     * no-ops instead of creating a second record. A non-blocking lock
     * attempt is used so a queue worker is never tied up waiting; a caller
     * that loses the race is simply told to retry shortly.
     */
    public function confirm(int $chatId, int $telegramUserId): void
    {
        $lock = Cache::lock("telegram_verify_confirm:{$telegramUserId}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId) {
            $this->processConfirmation($chatId, $telegramUserId);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_confirm_in_progress'));
        }
    }

    private function processConfirmation(int $chatId, int $telegramUserId): void
    {
        $draft = $this->drafts->get($telegramUserId);

        if ($draft === null || $draft['step'] !== 'confirm') {
            $this->telegram->sendMessage($chatId, __('telegram.verify_no_active_draft'));

            return;
        }

        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            // Unlinked mid-flow: always clear, never retained — see the
            // class docblock for why this differs from every rejection
            // branch below.
            $this->drafts->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.verify_confirm_unlinked'));

            return;
        }

        try {
            $verification = $this->travelerVerificationService->register($actor, $draft['data']);
        } catch (AuthorizationException $e) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_not_authorized'));

            return;
        } catch (RuntimeException $e) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_invalid_draft'));

            return;
        }

        $this->drafts->forget($telegramUserId);

        $this->telegram->sendMessage($chatId, __('telegram.verify_confirm_success', [
            'id' => $verification->id,
            'status' => $verification->status,
        ]));
    }

    /**
     * Routed here by TelegramCommandRouter for any plain-text (non-`/…`)
     * message when this telegram_user_id has an active
     * TravelerVerificationDraftStore draft — a no-op otherwise.
     */
    public function handleStepInput(int $chatId, int $telegramUserId, string $text): void
    {
        $draft = $this->drafts->get($telegramUserId);

        if ($draft === null) {
            return;
        }

        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->drafts->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $step = $draft['step'];

        if ($step === 'confirm') {
            // Submission only ever happens via `/confirmverification`
            // (Slice 11D-3) — any plain-text reply here just re-shows the
            // summary, same pattern as PostAdvertisementCommandHandler.
            $this->telegram->sendMessage($chatId, $this->summaryMessage($draft['data']));

            return;
        }

        $value = trim($text);

        $isRequired = in_array($step, self::REQUIRED_STEPS, true);
        $isSkipToken = $value === '' || $value === '-';

        if ($isSkipToken && $isRequired) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_required_field'));

            return;
        }

        if (! $isSkipToken) {
            $error = $this->validateStep($step, $value);

            if ($error !== null) {
                $this->telegram->sendMessage($chatId, $error);

                return;
            }
        }

        $draft['data'][$step] = $isSkipToken ? null : $value;
        $draft['step'] = $this->nextStep($step);

        $this->drafts->put($telegramUserId, $draft);

        if ($draft['step'] === 'confirm') {
            $this->telegram->sendMessage($chatId, $this->summaryMessage($draft['data']));

            return;
        }

        $this->telegram->sendMessage($chatId, __('telegram.verify_prompt_'.$draft['step']));
    }

    private function nextStep(string $currentStep): string
    {
        $index = array_search($currentStep, self::STEPS, true);

        return self::STEPS[$index + 1];
    }

    /**
     * The exact same shape rules
     * TravelerVerificationController::materialFieldRules() already applies
     * per field — no new constraint invented for Telegram.
     */
    private function validateStep(string $step, string $value): ?string
    {
        $rules = match ($step) {
            'origin_country' => ['nullable', 'string', 'max:2'],
            'origin_city' => ['nullable', 'string', 'max:255'],
            'destination_country' => ['nullable', 'string', 'max:2'],
            'destination_city' => ['nullable', 'string', 'max:255'],
            'flight_date' => ['required', 'date'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:2000'],
            default => ['nullable', 'string'],
        };

        $validator = Validator::make(['value' => $value], ['value' => $rules]);

        if ($validator->fails()) {
            return __('telegram.verify_invalid_value', ['error' => $validator->errors()->first('value')]);
        }

        return null;
    }

    private function summaryMessage(array $data): string
    {
        $lines = [__('telegram.verify_summary_title')];

        foreach (self::STEPS as $step) {
            if ($step === 'confirm') {
                continue;
            }

            $lines[] = __('telegram.verify_summary_line', [
                'field' => __('telegram.verify_field_'.$step),
                'value' => $data[$step] ?? '-',
            ]);
        }

        $lines[] = __('telegram.verify_summary_footer');

        return implode("\n", $lines);
    }
}
