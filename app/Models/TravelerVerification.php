<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Phase 2 Slice 10A — backend foundation for Registered Traveler. A
 * per-trip verification record, optionally linked to an Advertisement (see
 * the migration docblock for why the link is nullable and why this is a
 * separate table from `advertisements`).
 */
class TravelerVerification extends Model
{
    /** @use HasFactory<\Database\Factories\TravelerVerificationFactory> */
    use HasFactory, SoftDeletes;

    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUSES = [
        self::STATUS_PENDING,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_EXPIRED,
        self::STATUS_CANCELLED,
    ];

    /**
     * Whitelist of caller-suppliable fields — mirrors
     * Advertisement::MATERIAL_FIELDS. Administrative fields (status,
     * rejection_reason, reviewed_by, reviewed_at) are deliberately excluded
     * so a caller can never self-approve by submitting them in a request
     * body; only TravelerVerificationService may set those.
     */
    public const MATERIAL_FIELDS = [
        'advertisement_id',
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'flight_date',
        'contact_phone',
        'notes',
    ];

    protected $fillable = [
        'user_id',
        'advertisement_id',
        'status',
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'flight_date',
        'contact_phone',
        'notes',
        'rejection_reason',
        'reviewed_by',
        'reviewed_at',
    ];

    /**
     * contact_phone is private/staff-only (approved product decision): kept
     * out of array/JSON serialization by default so a future Resource or
     * Controller must explicitly opt in to exposing it, instead of
     * accidentally leaking it through a generic ->toArray()/->toJson() call.
     */
    protected $hidden = [
        'contact_phone',
    ];

    protected function casts(): array
    {
        return [
            'flight_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class);
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function isExpired(): bool
    {
        return $this->status === self::STATUS_EXPIRED;
    }

    public function isCancelled(): bool
    {
        return $this->status === self::STATUS_CANCELLED;
    }

    /**
     * Product decision: an approved registration stays active through the
     * day after the flight date, then is due for expiration starting the
     * day after that. Pure detection only — no side effect, no Command
     * built in this slice — same deliberate pattern as
     * Advertisement::isDueForExpiration()/scopeDueForExpiration(). Compares
     * whole calendar dates only (never a time-of-day), which is what keeps
     * this correct regardless of timezone.
     */
    public function isDueForExpiration(): bool
    {
        if (! $this->isApproved()) {
            return false;
        }

        return today()->greaterThan($this->flight_date->copy()->addDay());
    }

    /**
     * Phase 2 Slice 10D — the one and only definition of "safe to show on
     * the public Registered Traveler directory": approved AND not yet due
     * for expiration (mirrors Advertisement::isPubliclyVisible()'s exact
     * shape — a status check plus the negation of the model's own "due"
     * check, so the two can never silently drift apart). pending/rejected/
     * cancelled/expired are excluded purely by not being STATUS_APPROVED;
     * an approved record past its flight_date+1 grace day is excluded by
     * the isDueForExpiration() check even though no sweep Command has
     * flipped its status column yet (same documented reason as
     * isDueForExpiration() itself).
     */
    public function isPubliclyActive(): bool
    {
        return $this->isApproved() && ! $this->isDueForExpiration();
    }

    public function scopeOwnedBy(Builder $query, int $userId): Builder
    {
        return $query->where('user_id', $userId);
    }

    public function scopeOfStatus(Builder $query, string $status): Builder
    {
        return $query->where('status', $status);
    }

    /**
     * Query-level mirror of isDueForExpiration(): consumed by
     * TravelerVerificationQueryService's internal filters and by a future
     * sweep Command (not built in this slice).
     */
    public function scopeDueForExpiration(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_APPROVED)
            ->whereDate('flight_date', '<', today()->subDay());
    }

    /**
     * Query-level mirror of isPubliclyActive() — the sole scope consumed
     * by TravelerVerificationQueryService::publicQuery() (Slice 10D). Note
     * this is the exact negation of scopeDueForExpiration()'s boundary
     * (`flight_date < today - 1 day`), i.e. `flight_date >= today - 1 day`,
     * so the two scopes can never both match (or both miss) the same row.
     */
    public function scopePubliclyActive(Builder $query): Builder
    {
        return $query
            ->where('status', self::STATUS_APPROVED)
            ->whereDate('flight_date', '>=', today()->subDay());
    }
}
