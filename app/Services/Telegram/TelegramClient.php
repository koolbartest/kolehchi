<?php

namespace App\Services\Telegram;

use Illuminate\Support\Facades\Http;

/**
 * Phase 2 Slice 11A — thin wrapper over the Telegram Bot API HTTP
 * endpoint. Deliberately not a third-party SDK: a handful of REST calls
 * (sendMessage/setWebhook/deleteWebhook) do not justify an extra
 * dependency on this project (no new package was installed for this
 * slice, per the approved plan).
 */
class TelegramClient
{
    private readonly string $botToken;

    public function __construct(?string $botToken = null)
    {
        $this->botToken = $botToken ?? (string) config('koolbar.telegram.bot_token');
    }

    public function sendMessage(int $chatId, string $text): array
    {
        return $this->call('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
        ]);
    }

    /**
     * Phase 16F-A — used by App\Jobs\RetractAdvertisementTelegramPublicationsJob
     * to delete a specific previously-sent message. A `ok:false` response
     * (message already deleted, too old to delete, chat no longer
     * accessible, etc.) is a normal, successful Telegram answer, not a
     * failure — same documented contract as getChatMember() above; the
     * caller decides what an `ok:false` deletion means.
     */
    public function deleteMessage(int $chatId, int $messageId): array
    {
        return $this->call('deleteMessage', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);
    }

    public function setWebhook(string $url, string $secretToken): array
    {
        return $this->call('setWebhook', [
            'url' => $url,
            'secret_token' => $secretToken,
        ]);
    }

    public function deleteWebhook(): array
    {
        return $this->call('deleteWebhook');
    }

    /**
     * Phase 2 Slice 11C-A — used by App\Services\Telegram\
     * ChannelMembershipChecker. A `ok:false` response (e.g. the user has
     * never interacted with the chat) is a normal, successful Telegram
     * answer, not a failure — the caller is responsible for interpreting
     * the payload, not this thin wrapper.
     */
    public function getChatMember(string $chatId, int $userId): array
    {
        return $this->call('getChatMember', [
            'chat_id' => $chatId,
            'user_id' => $userId,
        ]);
    }

    /**
     * A 5 second timeout keeps any Telegram outage from stalling the
     * synchronous Website/API request cycle that
     * AdvertisementEligibilityService::ensureChannelMembership() now runs
     * in (Slice 11C-A) — a real connection-level failure (timeout, DNS,
     * TLS) throws here, which ChannelMembershipChecker relies on to
     * distinguish "Telegram is unreachable" from "Telegram answered
     * ok:false", the latter never throwing.
     */
    private function call(string $method, array $params = []): array
    {
        $response = Http::asForm()
            ->timeout(5)
            ->post("https://api.telegram.org/bot{$this->botToken}/{$method}", $params);

        return $response->json() ?? [];
    }
}
