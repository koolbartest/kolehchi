<?php

namespace App\Services\Telegram\Commands;

use App\Http\Resources\AdvertisementResource;
use App\Models\Advertisement;
use App\Models\User;
use App\Services\AdvertisementQueryService;
use App\Services\AdvertisementService;
use App\Services\Telegram\AdvertisementCancellationStore;
use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Phase 16D — text-based two-step Advertisement cancellation flow for the
 * advertisement's own owner, mirroring
 * App\Services\Telegram\Commands\PostAdvertisementCommandHandler's exact
 * `/post` → `/confirm` shape (list → select → explicit confirm command),
 * not callback-query/inline-button infrastructure — none exists anywhere
 * in this project (TelegramCommandRouter only ever reads `update.message`),
 * so this reuses the one confirmation pattern that already does.
 *
 * The only domain operation this class ever calls is
 * App\Services\AdvertisementService::cancelByOwner() (Phase 16D) — every
 * business rule (ownership, account standing, which statuses are
 * cancellable, the resulting STATUS_ARCHIVED transition, the audit log
 * entry) belongs to that Service/AdvertisementPolicy::cancel() alone; this
 * class only maps AuthorizationException/RuntimeException to a safe chat
 * message, exactly like every other Telegram command handler in this
 * project already does for its own Service call.
 *
 * `/myads` lists the caller's own currently cancellable advertisements
 * (pending_review or published — the exact two statuses
 * AdvertisementService::cancelByOwner() itself accepts, via
 * cancellableQuery() below, so nothing shown here can ever fail that
 * Service's own precondition).
 *
 * `/canceladvertisement <id>` validates the id against ownership and the
 * same cancellable-state precondition — via
 * AdvertisementQueryService::query($actor, ['user_id' => $actor->id]), the
 * identical "owner sees only their own rows, any status" scoping
 * App\Http\Livewire\Advertisements\MyAdvertisements already uses — then
 * stores only that one already-validated id in
 * AdvertisementCancellationStore and shows a confirmation prompt. An id
 * belonging to another user's advertisement, or one that is not currently
 * cancellable, is indistinguishable here from a non-existent one — the
 * exact same precedent
 * TravelerVerificationCommandHandler::cancelSpecificRequest() already
 * establishes for its own `/cancelverification <id>` flow.
 *
 * `/confirmcancel` takes no argument at all — it acts only on whatever id
 * was already validated and cached for this telegram_user_id, re-validated
 * fresh (ownership + cancellable state) a second time immediately before
 * calling cancelByOwner(). This closes the entire "tampered confirmation"
 * surface structurally: there is no user-suppliable id at this step for a
 * caller to tamper with in the first place. Cache::lock() around the
 * confirmation (keyed by telegram_user_id, mirroring
 * TravelerVerificationCommandHandler::confirm()'s identical non-blocking-
 * lock idiom) serializes a genuine double-tap; cancelByOwner()'s own row
 * lock + fresh status re-check is the actual correctness guarantee against
 * a duplicate transition regardless of which path a second attempt takes —
 * it finds the advertisement already archived and safely reports "not
 * cancellable" rather than transitioning or auditing twice. A genuinely
 * duplicate Telegram update (the same update_id redelivered) never reaches
 * this class twice at all — deduped upstream by
 * TelegramWebhookController's unique constraint.
 *
 * `/abortcancel` explicitly discards a pending confirmation. A pending
 * confirmation also expires naturally after
 * AdvertisementCancellationStore's own 10-minute TTL — a stale
 * confirmation is handled identically to no confirmation ever having been
 * requested (a safe "nothing pending" message, never an error).
 *
 * Never exposes phone/contact information, internal moderation notes, or
 * another user's Telegram username — every message here is built only from
 * the advertisement's own title/type/status/id (already the caller's own
 * data) via the same AdvertisementResource whitelist every other consumer
 * (public API, `/browse`, `/pendingads`) already relies on.
 */
class CancelAdvertisementCommandHandler
{
    private const RESULTS_LIMIT = 10;

    private const LOCK_TTL_SECONDS = 15;

    private const CANCELLABLE_STATUSES = [
        Advertisement::STATUS_PENDING_REVIEW,
        Advertisement::STATUS_PUBLISHED,
    ];

    public function __construct(
        private readonly AdvertisementCancellationStore $pending,
        private readonly TelegramActorResolver $actorResolver,
        private readonly AdvertisementQueryService $advertisements,
        private readonly AdvertisementService $advertisementService,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function list(int $chatId, int $telegramUserId): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $items = $this->cancellableQuery($actor)->take(self::RESULTS_LIMIT)->get();

        if ($items->isEmpty()) {
            $this->telegram->sendMessage($chatId, __('telegram.myads_empty'));

            return;
        }

        $lines = [__('telegram.myads_title')];

        foreach ($items as $advertisement) {
            $resolved = (new AdvertisementResource($advertisement))->resolve();

            $lines[] = __('telegram.myads_item', [
                'id' => $resolved['id'],
                'type' => $resolved['type'],
                'title' => $resolved['title'],
                'status' => $resolved['status'],
            ]);
        }

        $lines[] = __('telegram.myads_footer');

        $this->telegram->sendMessage($chatId, implode("\n\n", $lines));
    }

    public function request(int $chatId, int $telegramUserId, string $argument): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $argument = trim($argument);

        if ($argument === '' || ! ctype_digit($argument)) {
            $this->telegram->sendMessage($chatId, __('telegram.cancel_invalid_id'));

            return;
        }

        $advertisement = $this->cancellableQuery($actor)->find((int) $argument);

        if (! $advertisement) {
            $this->telegram->sendMessage($chatId, __('telegram.cancel_not_found'));

            return;
        }

        $this->pending->put($telegramUserId, $advertisement->id);

        $this->telegram->sendMessage($chatId, __('telegram.cancel_confirm_prompt', [
            'title' => $advertisement->title,
        ]));
    }

    public function confirm(int $chatId, int $telegramUserId): void
    {
        $lock = Cache::lock("telegram_ad_cancel_confirm:{$telegramUserId}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId) {
            $this->processConfirmation($chatId, $telegramUserId);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.cancel_confirm_in_progress'));
        }
    }

    public function abort(int $chatId, int $telegramUserId): void
    {
        if ($this->pending->get($telegramUserId) === null) {
            $this->telegram->sendMessage($chatId, __('telegram.cancel_nothing_pending'));

            return;
        }

        $this->pending->forget($telegramUserId);

        $this->telegram->sendMessage($chatId, __('telegram.cancel_aborted'));
    }

    private function processConfirmation(int $chatId, int $telegramUserId): void
    {
        $advertisementId = $this->pending->get($telegramUserId);

        if ($advertisementId === null) {
            $this->telegram->sendMessage($chatId, __('telegram.cancel_nothing_pending'));

            return;
        }

        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->pending->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $advertisement = $this->cancellableQuery($actor)->find($advertisementId);

        if (! $advertisement) {
            $this->pending->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.cancel_not_cancelable'));

            return;
        }

        try {
            $this->advertisementService->cancelByOwner($actor, $advertisement);
        } catch (AuthorizationException) {
            $this->pending->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.cancel_not_authorized'));

            return;
        } catch (RuntimeException) {
            $this->pending->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.cancel_not_cancelable'));

            return;
        }

        $this->pending->forget($telegramUserId);

        // Fail open: AdvertisementService::cancelByOwner() has already
        // committed by this point (its own DB::transaction() already
        // returned above), so nothing here can ever roll it back. A
        // Telegram-side failure sending this final success message is
        // logged and swallowed, never left to propagate — mirrors the
        // same Log::warning-not-throw convention
        // NotifyAdvertisementOwnerJob/NotifyTravelerVerificationApplicantJob
        // (Phase 16B/16C) already use for their own best-effort sends.
        try {
            $this->telegram->sendMessage($chatId, __('telegram.cancel_success', ['title' => $advertisement->title]));
        } catch (Throwable $e) {
            Log::warning('Telegram advertisement cancellation confirmation could not be sent.', [
                'advertisement_id' => $advertisement->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The single shared scoping rule list()/request()/confirm() all use:
     * the caller's own advertisements, restricted to the exact two
     * statuses AdvertisementService::cancelByOwner() itself accepts — kept
     * in one place so the three methods above can never silently drift out
     * of sync with each other or with the Service's own precondition.
     */
    private function cancellableQuery(User $actor): Builder
    {
        return $this->advertisements
            ->query($actor, ['user_id' => $actor->id])
            ->whereIn('status', self::CANCELLABLE_STATUSES);
    }
}
