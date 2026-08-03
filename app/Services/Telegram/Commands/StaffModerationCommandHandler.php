<?php

namespace App\Services\Telegram\Commands;

use App\Http\Resources\AdvertisementResource;
use App\Http\Resources\TravelerVerificationResource;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Services\AdvertisementQueryService;
use App\Services\AdvertisementService;
use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use App\Services\TravelerVerificationQueryService;
use App\Services\TravelerVerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Phase 2 Slice 11F-1 — handles `/pendingads` and `/pendingverifications`,
 * the first (read-only) Telegram Staff moderation commands. Deliberately
 * mirrors BrowseAdvertisementsCommandHandler/MyStatusCommandHandler's exact
 * shape: no business rule lives here. Which records are "pending" comes
 * entirely from AdvertisementQueryService::query()/
 * TravelerVerificationQueryService::query() (status filter only); who is
 * allowed to see every owner's pending queue — not just their own — is
 * decided entirely by AdvertisementPolicy::viewAnyStatus()/
 * TravelerVerificationPolicy::viewAnyStatus() via an explicit
 * Gate::forUser($actor)->denies(...) check before either query runs. This
 * is the exact same ability App\Http\Livewire\Admin\AdvertisementModeration/
 * TravelerVerificationModeration already gate their `mount()` on, and the
 * exact same ability each Query Service's own query() method re-checks
 * internally to decide the "every owner" vs "only this actor's own rows"
 * branch — so a non-staff actor is refused here with an explicit denial
 * message rather than silently falling back to seeing only their own
 * records (which is the correct behavior for `/mystatus`, but not for a
 * command whose entire purpose is a Staff-wide moderation queue).
 *
 * The Gate check is evaluated fresh on every call against a freshly
 * resolved $actor (TelegramActorResolver::resolve() always re-queries the
 * database — see its own docblock), so a role/permission revoked after the
 * Telegram account was linked takes effect on the very next command, with
 * no caching of the earlier authorization result anywhere in this class.
 *
 * Field exposure is entirely delegated to the two existing Resources
 * (AdvertisementResource, TravelerVerificationResource) — the same
 * whitelists every other consumer (public API, `/browse`, `/mystatus`)
 * already relies on — and formatLine() below additionally hand-picks only
 * the subset needed to identify an item for moderation (id, type/route/
 * title, owner name), deliberately never forwarding the resource's 'meta'
 * field or (for verifications) 'notes'/'advertisement_id'/'reviewed_at'
 * into the chat message. `contact_phone` is structurally impossible to leak
 * here: TravelerVerificationResource only includes it when the resolving
 * Request's user passes `viewAnyStatus`, and a Telegram-driven Job/console
 * call never has a bound Request user at all (see
 * MyStatusCommandHandler's docblock for the same guarantee) — true
 * regardless of how this class calls it.
 *
 * `/pendingads`/`/pendingverifications` (Slice 11F-1) remain read only — no
 * approve/reject/status-change of any kind happens in either method above,
 * exactly like BrowseAdvertisementsCommandHandler/MyStatusCommandHandler.
 * Any trailing text after either command word (e.g. `/pendingads foo`) is
 * never read by these methods (TelegramCommandRouter does not pass
 * $argument to either), so it is always silently ignored — the same
 * behavior `/browse` and `/mystatus` already have for any trailing text.
 *
 * Phase 2 Slice 11F-2 — added `/staffapprovead <id>` and
 * `/staffrejectad <id> [reason]`, the first *mutating* Telegram Staff
 * commands. No status transition, transaction, or audit write happens in
 * this class: both methods call AdvertisementService::approve()/reject()
 * directly (the exact same methods App\Http\Livewire\Admin\
 * AdvertisementModeration and Api\Admin\AdvertisementController already
 * call), and let it decide and throw everything — legality of the
 * transition (isPendingReview()), authorization (Gate::authorize('approve'
 * |'reject', ...) inside the Service, not duplicated here), the audit log
 * entry, and — for approve() only — the Slice 11E-2 Telegram publish call
 * (publishModeratorEvent(), renamed in Phase 17C-1). This class only maps
 * AuthorizationException/RuntimeException to a safe chat message, exactly
 * like PostAdvertisementCommandHandler::confirm() already does for
 * AdvertisementService::create(). reject() is never capable of publishing
 * (transitionAsModerator() only sets status=rejected, never published, and
 * publishModeratorEvent() is only ever called from approve()/restore()) —
 * this is a property of AdvertisementService itself, not something this
 * class enforces or could accidentally break.
 *
 * Concurrency: Cache::lock("telegram_staff_ad_moderate:{$id}", ...) is
 * acquired around the Service call, keyed by advertisement id (not
 * telegram_user_id — unlike PostAdvertisementCommandHandler::confirm()'s
 * per-caller lock, the race here is over the *item*, since two different
 * Staff members could plausibly target the same advertisement at once).
 * This is a UX improvement only (a clean "already being moderated"
 * message instead of a raw exception for the losing near-simultaneous
 * attempt) — the actual correctness guarantee against a duplicate
 * transition/duplicate publish is AdvertisementService::approve()/
 * reject()'s own isPendingReview() guard, which already makes a second
 * call against the same (now non-pending) row fail with RuntimeException
 * regardless of whether the lock was held. A genuinely duplicate Telegram
 * update (same update_id redelivered) never reaches this class twice at
 * all — deduped upstream by TelegramWebhookController's unique constraint.
 *
 * Argument parsing (parseIdAndReason()) is intentionally the only new
 * "logic" in this class, and it is pure syntax, not a business rule: the
 * leading token up to the first space must be a positive integer (id),
 * anything after that is the optional free-text reject reason (trimmed,
 * empty treated as null, shape-validated nullable|string|max:500 — the
 * same rule Api\Admin\AdvertisementController::reject() already applies;
 * the website Livewire's *required* reason is a stricter UI-only choice
 * this class deliberately does not copy). approveAdvertisement() parses
 * and discards any text after the id (an accidental reason typed after
 * `/staffapprovead 42` is simply ignored, mirroring `/pendingads`'
 * trailing-text-ignored precedent) since approve() takes no reason.
 *
 * Phase 2 Slice 11F-3 — added `/staffapproveverification <id>` and
 * `/staffrejectverification <id> [reason]`, the Registered Traveler
 * counterpart of Slice 11F-2, following the exact same shape: both methods
 * call TravelerVerificationService::approve()/reject() directly (the same
 * methods the website admin panel and Api\Admin\TravelerVerificationController
 * already call) and let it alone decide legality (isPending()),
 * authorization (Gate::authorize() inside the Service — including the
 * TravelerVerificationPolicy::canModerate() asymmetry where a plain `admin`
 * role is not, by itself, sufficient, unlike AdvertisementPolicy), and the
 * audit log entry (reviewed_by/reviewed_at). No Telegram publish concept
 * exists for TravelerVerification at all (unlike Advertisement's Slice
 * 11E-2) — TravelerVerificationService has no publisher dependency, so
 * nothing needs to be guarded against being triggered here. The same
 * parseIdAndReason()/validateReason() helpers below are reused verbatim
 * (pure syntax, not domain-specific), and the same per-item
 * Cache::lock()-around-the-Service-call concurrency pattern is repeated
 * with its own key prefix (`telegram_staff_verification_moderate:`) so an
 * advertisement moderation lock and a verification moderation lock for the
 * same numeric id can never collide.
 */
class StaffModerationCommandHandler
{
    private const RESULTS_LIMIT = 10;

    private const LOCK_TTL_SECONDS = 15;

    public function __construct(
        private readonly TelegramActorResolver $actorResolver,
        private readonly AdvertisementQueryService $advertisements,
        private readonly TravelerVerificationQueryService $verifications,
        private readonly AdvertisementService $advertisementService,
        private readonly TravelerVerificationService $travelerVerificationService,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function pendingAdvertisements(int $chatId, int $telegramUserId): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        if (Gate::forUser($actor)->denies('viewAnyStatus', Advertisement::class)) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_not_authorized'));

            return;
        }

        $items = $this->advertisements
            ->query($actor, ['status' => Advertisement::STATUS_PENDING_REVIEW])
            ->with('user')
            ->take(self::RESULTS_LIMIT)
            ->get();

        if ($items->isEmpty()) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_pendingads_empty'));

            return;
        }

        $lines = $items->map(fn (Advertisement $advertisement) => $this->formatAdvertisementLine(
            (new AdvertisementResource($advertisement))->resolve()
        ));

        $this->telegram->sendMessage($chatId, $lines->implode("\n\n"));
    }

    public function pendingTravelerVerifications(int $chatId, int $telegramUserId): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        if (Gate::forUser($actor)->denies('viewAnyStatus', TravelerVerification::class)) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_not_authorized'));

            return;
        }

        $items = $this->verifications
            ->query($actor, ['status' => TravelerVerification::STATUS_PENDING])
            ->with('user')
            ->take(self::RESULTS_LIMIT)
            ->get();

        if ($items->isEmpty()) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_pendingverifications_empty'));

            return;
        }

        $lines = $items->map(fn (TravelerVerification $verification) => $this->formatVerificationLine(
            (new TravelerVerificationResource($verification))->resolve()
        ));

        $this->telegram->sendMessage($chatId, $lines->implode("\n\n"));
    }

    private function formatAdvertisementLine(array $advertisement): string
    {
        return __('telegram.staff_pendingads_item', [
            'id' => $advertisement['id'],
            'type' => $advertisement['type'],
            'title' => $advertisement['title'],
            'origin' => $advertisement['origin']['city'] ?? '-',
            'destination' => $advertisement['destination']['city'] ?? '-',
            'owner' => $advertisement['owner']['name'] ?? '-',
        ]);
    }

    private function formatVerificationLine(array $verification): string
    {
        return __('telegram.staff_pendingverifications_item', [
            'id' => $verification['id'],
            'origin' => $verification['origin']['city'] ?? '-',
            'destination' => $verification['destination']['city'] ?? '-',
            'date' => $verification['flight_date'] ?? '-',
            'owner' => $verification['owner']['name'] ?? '-',
        ]);
    }

    public function approveAdvertisement(int $chatId, int $telegramUserId, string $argument): void
    {
        [$id, ] = $this->parseIdAndReason($argument);

        if ($id === null) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_invalid_advertisement_id'));

            return;
        }

        $lock = Cache::lock("telegram_staff_ad_moderate:{$id}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId, $id) {
            $this->processApprove($chatId, $telegramUserId, $id);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_moderation_in_progress'));
        }
    }

    public function rejectAdvertisement(int $chatId, int $telegramUserId, string $argument): void
    {
        [$id, $rawReason] = $this->parseIdAndReason($argument);

        if ($id === null) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_invalid_advertisement_id'));

            return;
        }

        $reasonError = $this->validateReason($rawReason);

        if ($reasonError !== null) {
            $this->telegram->sendMessage($chatId, $reasonError);

            return;
        }

        $lock = Cache::lock("telegram_staff_ad_moderate:{$id}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId, $id, $rawReason) {
            $this->processReject($chatId, $telegramUserId, $id, $rawReason);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_moderation_in_progress'));
        }
    }

    private function processApprove(int $chatId, int $telegramUserId, int $id): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $advertisement = Advertisement::find($id);

        if (! $advertisement) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_ad_not_found'));

            return;
        }

        try {
            $this->advertisementService->approve($actor, $advertisement);
        } catch (AuthorizationException) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_not_authorized'));

            return;
        } catch (RuntimeException) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_ad_not_pending'));

            return;
        }

        $this->telegram->sendMessage($chatId, __('telegram.staff_approve_success', ['id' => $id]));
    }

    private function processReject(int $chatId, int $telegramUserId, int $id, ?string $reason): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $advertisement = Advertisement::find($id);

        if (! $advertisement) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_ad_not_found'));

            return;
        }

        try {
            $this->advertisementService->reject($actor, $advertisement, $reason);
        } catch (AuthorizationException) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_not_authorized'));

            return;
        } catch (RuntimeException) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_ad_not_pending'));

            return;
        }

        $this->telegram->sendMessage($chatId, __('telegram.staff_reject_success', ['id' => $id]));
    }

    /**
     * @return array{0: ?int, 1: ?string}
     */
    private function parseIdAndReason(string $argument): array
    {
        $argument = trim($argument);
        $spacePos = strpos($argument, ' ');
        $idPart = $spacePos === false ? $argument : substr($argument, 0, $spacePos);
        $reasonPart = $spacePos === false ? '' : trim(substr($argument, $spacePos + 1));

        if ($idPart === '' || ! ctype_digit($idPart)) {
            return [null, null];
        }

        return [(int) $idPart, $reasonPart === '' ? null : $reasonPart];
    }

    private function validateReason(?string $reason): ?string
    {
        $validator = Validator::make(
            ['reason' => $reason],
            ['reason' => ['nullable', 'string', 'max:500']],
        );

        if ($validator->fails()) {
            return __('telegram.staff_invalid_reject_reason', ['error' => $validator->errors()->first('reason')]);
        }

        return null;
    }

    public function approveVerification(int $chatId, int $telegramUserId, string $argument): void
    {
        [$id, ] = $this->parseIdAndReason($argument);

        if ($id === null) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_invalid_verification_id'));

            return;
        }

        $lock = Cache::lock("telegram_staff_verification_moderate:{$id}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId, $id) {
            $this->processApproveVerification($chatId, $telegramUserId, $id);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_moderation_in_progress'));
        }
    }

    public function rejectVerification(int $chatId, int $telegramUserId, string $argument): void
    {
        [$id, $rawReason] = $this->parseIdAndReason($argument);

        if ($id === null) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_invalid_verification_id'));

            return;
        }

        $reasonError = $this->validateReason($rawReason);

        if ($reasonError !== null) {
            $this->telegram->sendMessage($chatId, $reasonError);

            return;
        }

        $lock = Cache::lock("telegram_staff_verification_moderate:{$id}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId, $id, $rawReason) {
            $this->processRejectVerification($chatId, $telegramUserId, $id, $rawReason);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_moderation_in_progress'));
        }
    }

    private function processApproveVerification(int $chatId, int $telegramUserId, int $id): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $verification = TravelerVerification::find($id);

        if (! $verification) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_verification_not_found'));

            return;
        }

        try {
            $this->travelerVerificationService->approve($actor, $verification);
        } catch (AuthorizationException) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_not_authorized'));

            return;
        } catch (RuntimeException) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_verification_not_pending'));

            return;
        }

        $this->telegram->sendMessage($chatId, __('telegram.staff_approve_verification_success', ['id' => $id]));
    }

    private function processRejectVerification(int $chatId, int $telegramUserId, int $id, ?string $reason): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $verification = TravelerVerification::find($id);

        if (! $verification) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_verification_not_found'));

            return;
        }

        try {
            $this->travelerVerificationService->reject($actor, $verification, $reason);
        } catch (AuthorizationException) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_not_authorized'));

            return;
        } catch (RuntimeException) {
            $this->telegram->sendMessage($chatId, __('telegram.staff_verification_not_pending'));

            return;
        }

        $this->telegram->sendMessage($chatId, __('telegram.staff_reject_verification_success', ['id' => $id]));
    }
}
