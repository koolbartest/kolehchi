<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Phase 2 Slice 11A — idempotency ledger row. See the migration docblock
 * for why this table exists (Telegram webhook delivery retries).
 */
class TelegramWebhookUpdate extends Model
{
    protected $fillable = [
        'update_id',
        'processed_at',
    ];

    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }
}
