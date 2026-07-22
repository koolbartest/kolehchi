<?php

namespace App\Services\Telegram\Commands;

use App\Exceptions\Telegram\TelegramLinkException;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TelegramLinkService;

/**
 * Phase 2 Slice 11A — handles `/start` and `/start <token>`. The only
 * business logic here is translating a Telegram deep-link payload into a
 * TelegramLinkService::consumeLinkToken() call and rendering its result as
 * a chat message; no linking rule is duplicated from that service.
 */
class StartCommandHandler
{
    public function __construct(
        private readonly TelegramLinkService $linkService,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function handle(int $chatId, int $telegramUserId, ?string $telegramUsername, string $payload): void
    {
        $token = trim($payload);

        if ($token === '') {
            $this->telegram->sendMessage($chatId, __('telegram.start_no_token'));

            return;
        }

        try {
            $this->linkService->consumeLinkToken($token, $telegramUserId, $telegramUsername);
        } catch (TelegramLinkException $e) {
            $this->telegram->sendMessage($chatId, __('telegram.'.$e->reason));

            return;
        }

        $this->telegram->sendMessage($chatId, __('telegram.link_success'));
    }
}
