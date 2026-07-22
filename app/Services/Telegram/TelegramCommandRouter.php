<?php

namespace App\Services\Telegram;

use App\Services\Telegram\Commands\BrowseAdvertisementsCommandHandler;
use App\Services\Telegram\Commands\MyStatusCommandHandler;
use App\Services\Telegram\Commands\StartCommandHandler;
use Illuminate\Support\Str;

/**
 * Phase 2 Slice 11A — single dispatch point translating a raw Telegram
 * Update payload into a call on the matching Command handler. Slice
 * 11B-11F add more `Str::startsWith()` branches here (and their own
 * handler classes under App\Services\Telegram\Commands) without touching
 * the webhook controller, the idempotency ledger, or ProcessTelegramUpdateJob.
 *
 * Phase 2 Slice 11B — added `/browse` and `/mystatus`, both read-only.
 * Every other command/text is still silently ignored.
 */
class TelegramCommandRouter
{
    public function __construct(
        private readonly StartCommandHandler $startHandler,
        private readonly BrowseAdvertisementsCommandHandler $browseHandler,
        private readonly MyStatusCommandHandler $myStatusHandler,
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

        if (Str::startsWith($text, '/start')) {
            $this->startHandler->handle(
                (int) $chatId,
                (int) $telegramUserId,
                $telegramUsername,
                trim(Str::after($text, '/start')),
            );

            return;
        }

        if (Str::startsWith($text, '/browse')) {
            $this->browseHandler->handle((int) $chatId);

            return;
        }

        if (Str::startsWith($text, '/mystatus')) {
            $this->myStatusHandler->handle((int) $chatId, (int) $telegramUserId);

            return;
        }
    }
}
