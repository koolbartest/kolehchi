<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 16F-A — one row per (advertisement, destination, event) that
 * App\Jobs\PublishAdvertisementToTelegramJob actually got a real
 * `message_id` back for. This is the only durable record of which
 * chat_id/message_id a given Advertisement broadcast actually went to —
 * required for App\Jobs\RetractAdvertisementTelegramPublicationsJob to ever
 * delete a specific previously-sent message; see that job's docblock and
 * the migration's docblock for why no existing column could safely stand
 * in for this table.
 *
 * `chat_id`/`telegram_message_id` are Telegram's own identifiers, captured
 * exactly as Telegram returned them at send time — never re-derived from
 * current config, so retraction still targets the correct chat even if
 * `koolbar.telegram.chat_id_*` config changes later.
 *
 * Never exposed through any public Resource/Controller — this is internal
 * bookkeeping only, consumed exclusively by
 * RetractAdvertisementTelegramPublicationsJob.
 */
class AdvertisementTelegramPublication extends Model
{
    public const STATUS_SENT = 'sent';

    public const STATUS_RETRACTED = 'retracted';

    protected $fillable = [
        'advertisement_id',
        'destination',
        'event',
        'chat_id',
        'telegram_message_id',
        'status',
        'retracted_at',
    ];

    protected function casts(): array
    {
        return [
            'chat_id' => 'integer',
            'telegram_message_id' => 'integer',
            'retracted_at' => 'datetime',
        ];
    }

    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class);
    }

    public function isSent(): bool
    {
        return $this->status === self::STATUS_SENT;
    }

    public function isRetracted(): bool
    {
        return $this->status === self::STATUS_RETRACTED;
    }
}
