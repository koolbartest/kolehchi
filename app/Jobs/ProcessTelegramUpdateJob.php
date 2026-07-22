<?php

namespace App\Jobs;

use App\Models\TelegramWebhookUpdate;
use App\Services\Telegram\TelegramCommandRouter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Phase 2 Slice 11A — runs off the database queue (TD-006), so a slow
 * command never blocks the webhook response. Holds the raw Telegram
 * Update array only; all interpretation happens in
 * App\Services\Telegram\TelegramCommandRouter.
 */
class ProcessTelegramUpdateJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(private readonly array $update)
    {
    }

    public function handle(TelegramCommandRouter $router): void
    {
        $router->handle($this->update);

        if (isset($this->update['update_id'])) {
            TelegramWebhookUpdate::query()
                ->where('update_id', $this->update['update_id'])
                ->update(['processed_at' => now()]);
        }
    }
}
