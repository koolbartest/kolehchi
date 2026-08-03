<?php

namespace App\Jobs;

use App\Http\Resources\AdvertisementResource;
use App\Models\Advertisement;
use App\Models\AdvertisementTelegramPublication;
use App\Models\TelegramDestination;
use App\Services\Telegram\TelegramClient;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Phase 2 Slice 11E-1 — the only place an Advertisement is ever broadcast
 * to Telegram. One job per (advertisement, destination) pair — dispatched
 * by App\Services\Telegram\AdvertisementPublisher, never directly by a
 * Controller/Livewire/Telegram command handler.
 *
 * ShouldQueueAfterCommit (not a per-dispatch `->afterCommit()` call) makes
 * "only after the database transaction that created/published this
 * Advertisement actually commits" an inherent property of this job class,
 * not something every future caller has to remember to opt into.
 *
 * ShouldBeUnique + uniqueId() below is the de-duplication mechanism
 * required by this slice: the key is `{advertisementId}:{destination}:
 * {event}`, so a genuine duplicate dispatch for the same Advertisement/
 * destination/event (e.g. a retried queue message, or — hypothetically —
 * two callers racing to publish the same event) can never result in two
 * broadcasts. It does NOT protect against two *different* events (e.g. a
 * future `approved` event in Slice 11E-2) being broadcast separately —
 * that is intentional, not a gap: those are genuinely different
 * broadcast-worthy moments.
 *
 * Each destination fails open independently: a missing chat id for *this*
 * job's destination only ever affects this job (this destination), never
 * the Advertisement record, never the other destination's job, and is
 * never retried (retrying a missing-configuration failure can never
 * succeed) — logged once and done. A genuine Telegram connectivity error
 * (TelegramClient::sendMessage() throwing) is different: that propagates
 * normally so Laravel's queue retries it up to $tries times, with
 * failed() logging only after every retry is exhausted.
 *
 * Phase 16F-A — on a real accepted send (`ok:true` with a message_id), this
 * job now also records one App\Models\AdvertisementTelegramPublication row
 * — the only durable place chat_id/message_id are ever persisted, required
 * for App\Jobs\RetractAdvertisementTelegramPublicationsJob to later delete
 * this exact message. An `ok:false` response still returns before that
 * point (nothing was actually sent, nothing to record); an unexpected
 * `ok:true` with no message_id is likewise not recorded (see handle()).
 *
 * Phase 17E-B — the destination chat id is now resolved via
 * App\Models\TelegramDestination::resolveChatId() instead of reading
 * config() directly; that method itself falls back to the exact same
 * config key when no seeded destination row (or no value for this specific
 * destination) exists, so this change is provably behavior-preserving for
 * every environment, seeded or not.
 */
class PublishAdvertisementToTelegramJob implements ShouldQueue, ShouldQueueAfterCommit, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly int $advertisementId,
        public readonly string $destination,
        public readonly string $event,
    ) {
    }

    public function uniqueId(): string
    {
        return "{$this->advertisementId}:{$this->destination}:{$this->event}";
    }

    /**
     * Safety net only: the lock is normally released the moment this job
     * finishes processing (success or final failure), long before an hour
     * passes. This TTL just bounds how long a stuck/crashed worker could
     * ever block a legitimate re-dispatch of the exact same key.
     */
    public function uniqueFor(): int
    {
        return 3600;
    }

    public function handle(TelegramClient $telegram): void
    {
        // Phase 17E-B: resolves the seeded TelegramDestination default row
        // first, falling back to this same config key only when no row (or
        // no value for this specific destination) exists — see
        // TelegramDestination::resolveChatId()'s own docblock.
        $chatId = TelegramDestination::resolveChatId($this->destination);

        if (! $chatId) {
            Log::warning('Telegram advertisement broadcast skipped: destination chat id is not configured.', [
                'advertisement_id' => $this->advertisementId,
                'destination' => $this->destination,
            ]);

            return;
        }

        $advertisement = Advertisement::find($this->advertisementId);

        // Gone, or no longer publicly published, by the time this job ran
        // (e.g. suspended within seconds of creation) — nothing to
        // broadcast. Not a failure, no retry.
        if (! $advertisement || ! $advertisement->isPublished()) {
            return;
        }

        $resolved = (new AdvertisementResource($advertisement))->resolve();

        $result = $telegram->sendMessage($chatId, __('telegram.publish_item', [
            'id' => $resolved['id'],
            'type' => $resolved['type'],
            'title' => $resolved['title'],
            'origin' => $resolved['origin']['city'] ?? '-',
            'destination' => $resolved['destination']['city'] ?? '-',
        ]));

        // A Telegram-side rejection (e.g. bot not a member of that chat)
        // is `ok: false` without throwing (TelegramClient's documented
        // contract — see ChannelMembershipChecker for the same
        // distinction) and is never retryable, so it is logged and not
        // re-thrown; a real connection failure throws inside sendMessage()
        // itself and is left to propagate, so the queue's own retry
        // mechanism (and failed() below) handles it.
        if (! ($result['ok'] ?? false)) {
            Log::warning('Telegram advertisement broadcast was not accepted by Telegram.', [
                'advertisement_id' => $this->advertisementId,
                'destination' => $this->destination,
            ]);

            return;
        }

        // Phase 16F-A — the only durable record of which chat_id/message_id
        // this specific broadcast actually landed at, required for
        // App\Jobs\RetractAdvertisementTelegramPublicationsJob to ever
        // delete it later. Only written when Telegram actually handed back
        // a real message_id (an `ok:true` with a missing message_id would
        // be an unprecedented/malformed Telegram response — nothing to
        // record, nothing retractable, so it is silently skipped rather
        // than persisting a row this project could never act on).
        $messageId = $result['result']['message_id'] ?? null;

        if ($messageId !== null) {
            AdvertisementTelegramPublication::create([
                'advertisement_id' => $this->advertisementId,
                'destination' => $this->destination,
                'event' => $this->event,
                'chat_id' => $chatId,
                'telegram_message_id' => $messageId,
                'status' => AdvertisementTelegramPublication::STATUS_SENT,
            ]);
        }
    }

    public function failed(\Throwable $exception): void
    {
        Log::warning('Telegram advertisement broadcast failed after all retry attempts.', [
            'advertisement_id' => $this->advertisementId,
            'destination' => $this->destination,
            'exception' => $exception->getMessage(),
        ]);
    }
}
