<?php

namespace App\Jobs;

use App\Models\AdvertisementTelegramPublication;
use App\Services\Telegram\TelegramClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 16F-A — the only place a previously-sent Telegram advertisement
 * broadcast is ever retracted (message deleted). One job per Advertisement,
 * processing every one of its still-`sent`
 * App\Models\AdvertisementTelegramPublication rows (one per destination/
 * event it was actually broadcast to — see that model's docblock) —
 * mirrors App\Jobs\PublishAdvertisementToTelegramJob's own
 * ShouldQueueAfterCommit + ShouldBeUnique shape and fail-open philosophy,
 * on the retracting side of the same lifecycle.
 *
 * Dispatched only from App\Services\AdvertisementService, immediately after
 * each of the five status transitions that remove an Advertisement from
 * public active results while it may have previously been published:
 * cancelByOwner(), reject(), suspend(), archive(), and
 * expireDueForSystemSweep() — never from a Controller/Livewire/Telegram
 * command handler directly. Never dispatched from update(): an edit that
 * keeps an Advertisement published (cargo/companion), or that reverts a
 * published traveler ad back to pending_review, is deliberately not a
 * retraction trigger — see the Phase 16F-A architecture report for why
 * that reversion case is intentionally left out of this phase's scope.
 * Dispatching unconditionally (rather than the Service pre-checking
 * "was this ever actually published") keeps every one of those five call
 * sites a single line — the query below is what actually decides whether
 * there is anything to do, exactly like
 * PublishAdvertisementToTelegramJob's own destination-config check already
 * does on the publish side.
 *
 * Idempotent by construction, not by a lock: each row only ever moves from
 * `sent` to `retracted` once, inside this job's own loop. A retried job
 * (redispatch, a queue retry after a mid-run connection failure, or a
 * second independent dispatch for the same advertisement) simply finds
 * fewer or zero `sent` rows left to act on and safely no-ops for whatever
 * was already retracted — no lock is needed because re-running the same
 * query and re-processing an already-`retracted` row is never reachable
 * (the query itself excludes it).
 *
 * Telegram's own `ok:false` response for `deleteMessage` (message already
 * deleted, too old to delete, chat no longer accessible, etc.) is not
 * distinguished by reason — mirrors PublishAdvertisementToTelegramJob's
 * identical treatment of its own `ok:false`: logged once, the row is still
 * marked retracted (nothing further can be done for that specific message;
 * retrying an already-rejected deletion can never succeed), and processing
 * continues to the next row. This is also what makes an already-missing
 * Telegram message safe: Telegram itself reports `ok:false` for it, this
 * job treats that exactly like any other terminal rejection, and the row
 * ends up `retracted` either way. A genuine connection failure
 * (TelegramClient::deleteMessage() throwing) is left to propagate so
 * Laravel's queue retry mechanism retries the whole job; whatever rows were
 * already marked retracted earlier in the same run stay retracted, so a
 * retry only ever has less work left to do.
 *
 * Never logs chat_id, telegram_message_id, or any advertisement content —
 * only the advertisement id, the internal publication row id, and the
 * destination label, mirroring PublishAdvertisementToTelegramJob's own log
 * shape.
 */
class RetractAdvertisementTelegramPublicationsJob implements ShouldQueue, ShouldQueueAfterCommit, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $advertisementId,
    ) {
    }

    public function uniqueId(): string
    {
        return (string) $this->advertisementId;
    }

    /**
     * Safety net only — see PublishAdvertisementToTelegramJob::uniqueFor()
     * for the identical rationale.
     */
    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(TelegramClient $telegram): void
    {
        $publications = AdvertisementTelegramPublication::query()
            ->where('advertisement_id', $this->advertisementId)
            ->where('status', AdvertisementTelegramPublication::STATUS_SENT)
            ->get();

        foreach ($publications as $publication) {
            $result = $telegram->deleteMessage($publication->chat_id, $publication->telegram_message_id);

            if (! ($result['ok'] ?? false)) {
                Log::warning('Telegram advertisement retraction was not accepted by Telegram.', [
                    'advertisement_id' => $this->advertisementId,
                    'publication_id' => $publication->id,
                    'destination' => $publication->destination,
                ]);
            }

            $publication->forceFill([
                'status' => AdvertisementTelegramPublication::STATUS_RETRACTED,
                'retracted_at' => now(),
            ])->save();
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Telegram advertisement retraction failed after all retry attempts.', [
            'advertisement_id' => $this->advertisementId,
            'exception' => $exception->getMessage(),
        ]);
    }
}
