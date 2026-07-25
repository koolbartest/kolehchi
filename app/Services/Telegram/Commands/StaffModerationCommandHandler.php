<?php

namespace App\Services\Telegram\Commands;

use App\Http\Resources\AdvertisementResource;
use App\Http\Resources\TravelerVerificationResource;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Services\AdvertisementQueryService;
use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use App\Services\TravelerVerificationQueryService;
use Illuminate\Support\Facades\Gate;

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
 * No approve/reject/status-change of any kind happens in this class — read
 * only, exactly like BrowseAdvertisementsCommandHandler/
 * MyStatusCommandHandler. Any trailing text after the command word (e.g.
 * `/pendingads foo`) is never read by these methods (TelegramCommandRouter
 * does not pass $argument to either), so it is always silently ignored —
 * the same behavior `/browse` and `/mystatus` already have for any trailing
 * text.
 */
class StaffModerationCommandHandler
{
    private const RESULTS_LIMIT = 10;

    public function __construct(
        private readonly TelegramActorResolver $actorResolver,
        private readonly AdvertisementQueryService $advertisements,
        private readonly TravelerVerificationQueryService $verifications,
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
}
