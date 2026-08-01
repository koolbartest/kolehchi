<?php

namespace App\Jobs;

use App\Models\TravelerVerification;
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
 * Phase 16C — the Registered Traveler counterpart of
 * App\Jobs\NotifyAdvertisementOwnerJob (Phase 16B); mirrors that class's
 * exact shape and every one of its documented guarantees (queue-after-commit
 * so a rolled-back moderation attempt never dispatches this job;
 * ShouldBeUnique keyed by {travelerVerificationId}:{event} so a queue
 * redelivery or a caller invoking this twice for the same outcome can never
 * double-send; fail-open on any Telegram-side problem; logged, never
 * thrown, so a Telegram outage can never affect the moderation transaction
 * or the web/staff moderation flow that already committed before this job
 * ever runs). Dispatched only from
 * App\Services\TravelerVerificationService::approve()/reject(), after
 * transitionAsStaff()'s own DB::transaction() has already committed.
 *
 * Re-resolves the TravelerVerification fresh at execution time (never
 * trusts a serialized model instance, same convention as
 * NotifyAdvertisementOwnerJob) and silently no-ops — not an error, not
 * retried — when: the record no longer exists; its applicant has no linked
 * telegram_user_id (the normal, expected case for most users today); or its
 * current status no longer matches the outcome $event describes (e.g. a
 * since-cancelled or since-expired record).
 *
 * The message never includes the moderator/reviewer identity, internal
 * moderation notes, passport number, passport image or document paths (no
 * such field exists anywhere on TravelerVerification — see that model's own
 * docblock), photo ID information, phone, Telegram username, or any
 * internal id — only the request's own origin/destination (already
 * self-authored, applicant-visible data, the same fields already shown via
 * `/mystatus`) and, for a rejection, the exact same applicant-visible
 * rejection_reason already shown on the website. contact_phone/notes are
 * never read by this class at all.
 */
class NotifyTravelerVerificationApplicantJob implements ShouldQueue, ShouldQueueAfterCommit, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $travelerVerificationId,
        public readonly string $event,
    ) {
    }

    public function uniqueId(): string
    {
        return "{$this->travelerVerificationId}:{$this->event}";
    }

    /**
     * Safety net only — mirrors NotifyAdvertisementOwnerJob's identical
     * rationale: the lock is normally released the moment this job finishes
     * (success or final failure), long before an hour passes.
     */
    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(TelegramClient $telegram): void
    {
        $verification = TravelerVerification::with('user')->find($this->travelerVerificationId);

        if (! $verification || ! $verification->user || ! $verification->user->telegram_user_id) {
            return;
        }

        if ($this->event === 'approved' && ! $verification->isApproved()) {
            return;
        }

        if ($this->event === 'rejected' && ! $verification->isRejected()) {
            return;
        }

        $origin = $verification->origin_city ?? $verification->origin_country ?? '-';
        $destination = $verification->destination_city ?? $verification->destination_country ?? '-';

        $message = $this->event === 'approved'
            ? __('telegram.notify_verification_approved', ['origin' => $origin, 'destination' => $destination])
            : __('telegram.notify_verification_rejected', [
                'origin' => $origin,
                'destination' => $destination,
                'reason' => $verification->rejection_reason ?? __('telegram.notify_verification_rejected_no_reason'),
            ]);

        $result = $telegram->sendMessage($verification->user->telegram_user_id, $message);

        // Mirrors NotifyAdvertisementOwnerJob's identical distinction: a
        // Telegram-side rejection (`ok: false`, e.g. the user never started
        // a chat with the bot) is a normal, non-retryable answer, logged and
        // done; a real connection failure throws inside sendMessage() itself
        // and is left to propagate to the queue's own retry mechanism and
        // failed() below.
        if (! ($result['ok'] ?? false)) {
            Log::warning('Telegram traveler verification moderation notification was not accepted by Telegram.', [
                'traveler_verification_id' => $this->travelerVerificationId,
                'event' => $this->event,
            ]);
        }
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Telegram traveler verification moderation notification failed after all retry attempts.', [
            'traveler_verification_id' => $this->travelerVerificationId,
            'event' => $this->event,
            'exception' => $exception->getMessage(),
        ]);
    }
}
