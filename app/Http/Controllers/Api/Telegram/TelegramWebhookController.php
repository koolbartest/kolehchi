<?php

namespace App\Http\Controllers\Api\Telegram;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessTelegramUpdateJob;
use App\Models\TelegramWebhookUpdate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Phase 2 Slice 11A — the only public entry point of the Telegram
 * integration (`POST /api/telegram/v1/webhook`, secret verified by
 * App\Http\Middleware\VerifyTelegramWebhookSecret before this class ever
 * runs). Deliberately thin: verify has already happened, dedupe by
 * update_id, enqueue, return 200 immediately. No Telegram command is ever
 * interpreted here — that happens in App\Jobs\ProcessTelegramUpdateJob /
 * App\Services\Telegram\TelegramCommandRouter, off the request/response
 * cycle, so a slow/heavy command never risks Telegram's webhook delivery
 * timeout or ties up a web worker.
 *
 * Idempotency relies on the unique constraint on `telegram_webhook_updates.
 * update_id`, not a prior SELECT — Telegram can, and does, redeliver the
 * same update_id when it does not receive a timely 200, so a race between
 * two near-simultaneous deliveries of the same update must not queue the
 * job twice. Illuminate\Database\UniqueConstraintViolationException lets
 * this be distinguished cleanly from any other database failure (which
 * should still surface as a real error, not be silently swallowed as "a
 * duplicate").
 */
class TelegramWebhookController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $updateId = $request->integer('update_id');

        if ($updateId <= 0) {
            return response()->json(['ok' => true]);
        }

        try {
            TelegramWebhookUpdate::query()->create(['update_id' => $updateId]);
        } catch (UniqueConstraintViolationException) {
            return response()->json(['ok' => true]);
        }

        ProcessTelegramUpdateJob::dispatch($request->all());

        return response()->json(['ok' => true]);
    }
}
