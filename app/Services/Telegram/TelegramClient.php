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

    private function call(string $method, array $params = []): array
    {
        $response = Http::asForm()->post("https://api.telegram.org/bot{$this->botToken}/{$method}", $params);

        return $response->json() ?? [];
    }
}
