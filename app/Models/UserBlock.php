<?php

namespace App\Models;

use App\Enums\UserBlockStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 15B-A — domain foundation. One row per ordered (blocker_id,
 * blocked_id) pair, enforced by a hard unique database constraint (see the
 * migration's own docblock). App\Services\UserBlockService::block()/
 * unblock() are the sole write paths — block() creates the row on first use
 * and reactivates it (status back to `active`) on every subsequent call for
 * an already-`lifted` pair, rather than ever inserting a second row for the
 * same pair.
 *
 * No phone, Telegram username, or released contact detail is ever a column
 * or attribute on this model — a block is purely a relationship between two
 * user IDs.
 */
class UserBlock extends Model
{
    /** @use HasFactory<\Database\Factories\UserBlockFactory> */
    use HasFactory;

    protected $fillable = [
        'blocker_id',
        'blocked_id',
        'status',
        'blocked_at',
        'unblocked_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => UserBlockStatus::class,
            'blocked_at' => 'datetime',
            'unblocked_at' => 'datetime',
        ];
    }

    public function blocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocker_id');
    }

    public function blocked(): BelongsTo
    {
        return $this->belongsTo(User::class, 'blocked_id');
    }

    public function isActive(): bool
    {
        return $this->status === UserBlockStatus::Active;
    }

    public function isLifted(): bool
    {
        return $this->status === UserBlockStatus::Lifted;
    }
}
