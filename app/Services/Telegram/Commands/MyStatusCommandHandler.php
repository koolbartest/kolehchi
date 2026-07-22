<?php

namespace App\Services\Telegram\Commands;

use App\Http\Resources\TravelerVerificationResource;
use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use App\Services\TravelerVerificationQueryService;

/**
 * Phase 2 Slice 11B — handles `/mystatus`. No TravelerVerification business
 * logic lives here: which records exist and their status come entirely
 * from TravelerVerificationQueryService::query(); rendering goes through
 * TravelerVerificationResource (the same whitelist the API returns), which
 * only exposes contact_phone when the resolving Request's user passes the
 * `viewAnyStatus` staff ability — never true for a Telegram-driven Job/
 * console Request, so contact_phone can never leak here either.
 *
 * Deliberately always passes an explicit `user_id` filter equal to the
 * resolved actor's own id: TravelerVerificationQueryService::query()
 * returns *every* user's records for a staff actor when no user_id filter
 * is given (see that class's docblock — the correct behavior for the
 * admin review UI, which this is not). `/mystatus` is a personal command,
 * so a Telegram account happening to belong to a staff member must still
 * only ever see their own requests here, never an admin-wide dump; the
 * explicit filter guarantees that regardless of the actor's role. For a
 * non-staff actor, this filter is a no-op (query() already unconditionally
 * scopes non-staff callers to their own records and ignores any
 * caller-supplied user_id), so this is safe either way.
 */
class MyStatusCommandHandler
{
    private const RESULTS_LIMIT = 5;

    public function __construct(
        private readonly TelegramActorResolver $actorResolver,
        private readonly TravelerVerificationQueryService $verifications,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function handle(int $chatId, int $telegramUserId): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $items = $this->verifications->query($actor, ['user_id' => $actor->id])
            ->take(self::RESULTS_LIMIT)
            ->get();

        if ($items->isEmpty()) {
            $this->telegram->sendMessage($chatId, __('telegram.mystatus_empty'));

            return;
        }

        $lines = $items->map(fn ($verification) => $this->formatLine(
            (new TravelerVerificationResource($verification))->resolve()
        ));

        $this->telegram->sendMessage($chatId, $lines->implode("\n\n"));
    }

    private function formatLine(array $verification): string
    {
        return __('telegram.mystatus_item', [
            'id' => $verification['id'],
            'status' => $verification['status'],
            'origin' => $verification['origin']['city'] ?? '-',
            'destination' => $verification['destination']['city'] ?? '-',
            'date' => $verification['flight_date'] ?? '-',
        ]);
    }
}
