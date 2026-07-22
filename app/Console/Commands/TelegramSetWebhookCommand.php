<?php

namespace App\Console\Commands;

use App\Services\Telegram\TelegramClient;
use Illuminate\Console\Command;

/**
 * Phase 2 Slice 11A — operational tooling: registers this application's
 * webhook URL (and the shared secret Telegram must echo back on every
 * delivery) with the Telegram Bot API. Run once per environment/bot token
 * (e.g. after deploying, or after rotating TELEGRAM_WEBHOOK_SECRET).
 */
class TelegramSetWebhookCommand extends Command
{
    protected $signature = 'telegram:set-webhook';

    protected $description = "Register this application's webhook URL with the Telegram Bot API.";

    public function handle(TelegramClient $telegram): int
    {
        $secret = (string) config('koolbar.telegram.webhook_secret');

        if ($secret === '') {
            $this->error('TELEGRAM_WEBHOOK_SECRET is not configured.');

            return self::FAILURE;
        }

        $url = route('api.telegram.webhook');
        $result = $telegram->setWebhook($url, $secret);

        if (! ($result['ok'] ?? false)) {
            $this->error('Failed to register webhook: '.($result['description'] ?? 'unknown error'));

            return self::FAILURE;
        }

        $this->info("Webhook registered: {$url}");

        return self::SUCCESS;
    }
}
