<?php

namespace App\Jobs;

use App\Models\Advertisement;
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
 * Phase 16B — the only place an Advertisement owner is ever personally
 * notified of a staff moderation result (approve/reject). Dispatched only
 * from App\Services\AdvertisementService::approve()/reject(), after
 * transitionAsModerator()'s own DB::transaction() has already committed —
 * mirrors App\Jobs\PublishAdvertisementToTelegramJob's exact shape and every
 * one of its documented guarantees (queue-after-commit so a rolled-back
 * moderation attempt never dispatches this job; ShouldBeUnique keyed by
 * {advertisementId}:{event} so a queue redelivery or a caller invoking this
 * twice for the same outcome can never double-send; fail-open on any
 * Telegram-side problem; logged, never thrown, so a Telegram outage can
 * never affect the moderation transaction or the web/staff moderation flow
 * that already committed before this job ever runs) — scoped to a single
 * owner DM instead of a public group/channel broadcast.
 *
 * Re-resolves the Advertisement fresh at execution time (never trusts a
 * serialized model instance, same convention as
 * PublishAdvertisementToTelegramJob) and silently no-ops — not an error,
 * not retried — when: the advertisement no longer exists; its owner has no
 * linked telegram_user_id (the normal, expected case for most users today);
 * or its current status no longer matches the outcome $event describes
 * (e.g. a since-reversed moderation action), mirroring
 * PublishAdvertisementToTelegramJob's own isPublished() re-check rather
 * than trusting the state at dispatch time.
 *
 * The message never includes the moderator/reviewer identity, internal
 * moderation notes, phone, Telegram username, passport/verification-document
 * data, or any internal id — only the advertisement's own title (already
 * self-authored, public-facing data) and, for a rejection, the exact same
 * public-facing rejection_reason already shown to the owner on the website.
 */
class NotifyAdvertisementOwnerJob implements ShouldQueue, ShouldQueueAfterCommit, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $advertisementId,
        public readonly string $event,
    ) {
    }

    public function uniqueId(): string
    {
        return "{$this->advertisementId}:{$this->event}";
    }

    /**
     * Safety net only — mirrors PublishAdvertisementToTelegramJob's
     * identical rationale: the lock is normally released the moment this
     * job finishes (success or final failure), long before an hour passes.
     */
    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(TelegramClient $telegram): void
    {
        $advertisement = Advertisement::with('user')->find($this->advertisementId);

        if (! $advertisement || ! $advertisement->user || ! $advertisement->user->telegram_user_id) {
            return;
        }

        if ($this->event === 'approved' && ! $advertisement->isPublished()) {
            return;
        }

        if ($this->event === 'rejected' && ! $advertisement->isRejected()) {
            return;
        }

        $message = $this->event === 'approved'
            ? __('telegram.notify_ad_approved', ['title' => $advertisement->title])
            : __('telegram.notify_ad_rejected', [
                'title' => $advertisement->title,
                'reason' => $advertisement->rejection_reason ?? __('telegram.notify_ad_rejected_no_reason'),
            ]);

        $result = $telegram->sendMessage($advertisement->user->telegram_user_id, $message);

        // Mirrors PublishAdvertisementToTelegramJob's identical distinction:
        // a Telegram-side rejection (`ok: false`, e.g. the user never
        // started a chat with the bot) is a normal, non-retryable answer,
        // logged and done; a real connection failure throws inside
        // sendMessage() itself and is left to propagate to the queue's own
        // retry mechanism and failed() below.
        if (! ($result['ok'] ?? false)) {
            Log::warning('Telegram advertisement moderation notification was not accepted by Telegram.', [
                'advertisement_id' => $this->advertisementId,
                'event' => $this->event,
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Telegram advertisement moderation notification failed after all retry attempts.', [
            'advertisement_id' => $this->advertisementId,
            'event' => $this->event,
            'exception' => $exception->getMessage(),
        ]);
    }
}
