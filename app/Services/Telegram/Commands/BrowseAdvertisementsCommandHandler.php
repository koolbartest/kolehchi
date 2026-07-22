<?php

namespace App\Services\Telegram\Commands;

use App\Http\Resources\AdvertisementResource;
use App\Services\AdvertisementQueryService;
use App\Services\Telegram\TelegramClient;

/**
 * Phase 2 Slice 11B — handles `/browse`. No Advertisement business logic
 * lives here: visibility is entirely decided by
 * AdvertisementQueryService::publicQuery() (the exact same central query
 * the public `/api/v1/advertisements` endpoint and the public web Browse
 * page use — a published, non-expired advertisement only). This handler's
 * only job is fetching a small page of that same query and rendering it
 * as chat text via AdvertisementResource (the same whitelist the public
 * API returns), so no field-exposure decision is duplicated either.
 * Deliberately available without a linked Telegram account — this is
 * public data, same as the public API/web routes require no auth.
 */
class BrowseAdvertisementsCommandHandler
{
    private const RESULTS_LIMIT = 5;

    public function __construct(
        private readonly AdvertisementQueryService $advertisements,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function handle(int $chatId): void
    {
        $items = $this->advertisements->publicQuery()
            ->with('user')
            ->take(self::RESULTS_LIMIT)
            ->get();

        if ($items->isEmpty()) {
            $this->telegram->sendMessage($chatId, __('telegram.browse_empty'));

            return;
        }

        $lines = $items->map(fn ($advertisement) => $this->formatLine(
            (new AdvertisementResource($advertisement))->resolve()
        ));

        $this->telegram->sendMessage($chatId, $lines->implode("\n\n"));
    }

    private function formatLine(array $advertisement): string
    {
        return __('telegram.browse_item', [
            'id' => $advertisement['id'],
            'type' => $advertisement['type'],
            'title' => $advertisement['title'],
            'origin' => $advertisement['origin']['city'] ?? '-',
            'destination' => $advertisement['destination']['city'] ?? '-',
        ]);
    }
}
