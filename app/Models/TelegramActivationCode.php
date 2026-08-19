<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kolehchi registration redesign Slice 4 — see the migration docblock for
 * why only a hash is stored, never the raw code, and why telegram_user_id
 * is a snapshot rather than a live read. Consumed exclusively through
 * App\Services\Telegram\TelegramActivationService — no Controller/Livewire
 * component ever writes to this table directly.
 */
class TelegramActivationCode extends Model
{
    protected $fillable = [
        'user_id',
        'telegram_user_id',
        'code_hash',
        'expires_at',
        'attempts',
        'used_at',
        'sent_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'sent_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
