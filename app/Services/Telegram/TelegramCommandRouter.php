<?php

namespace App\Services\Telegram;

use App\Services\Telegram\Commands\BrowseAdvertisementsCommandHandler;
use App\Services\Telegram\Commands\MyStatusCommandHandler;
use App\Services\Telegram\Commands\PostAdvertisementCommandHandler;
use App\Services\Telegram\Commands\StartCommandHandler;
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
 * No Registered Traveler business logic is introduced in this slice — the
 * `match` below is purely routing, unchanged in scope from Slice 11C-B-2.
 */
class TelegramCommandRouter
{
    public function __construct(
        private readonly StartCommandHandler $startHandler,
        private readonly BrowseAdvertisementsCommandHandler $browseHandler,
        private readonly MyStatusCommandHandler $myStatusHandler,
        private readonly PostAdvertisementCommandHandler $postAdvertisementHandler,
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
            '/post' => $this->postAdvertisementHandler->start($chatId, $telegramUserId),
            '/cancel' => $this->postAdvertisementHandler->cancel($chatId, $telegramUserId),
            '/confirm' => $this->postAdvertisementHandler->confirm($chatId, $telegramUserId),
            default => Str::startsWith($text, '/') ? null : $this->routeStepInput($chatId, $telegramUserId, $text),
        };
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
     * currently in progress. Only PostAdvertisementCommandHandler exists as
     * of Slice 11D-1; it already no-ops when the sender has no active
     * draft, so this preserves Slice 11C-B-1's exact behavior. Slice 11D-2
     * adds a second branch here (Registered Traveler draft), not a second
     * routing mechanism.
     */
    private function routeStepInput(int $chatId, int $telegramUserId, string $text): void
    {
        $this->postAdvertisementHandler->handleStepInput($chatId, $telegramUserId, $text);
    }
}
