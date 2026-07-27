<?php

namespace App\Models;

use App\Enums\ContactRequestStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Phase 13A — domain foundation only. No accept/decline/cancel/expire
 * transition, no contact-detail release, and no Controller/Livewire/API/
 * Telegram surface exists yet for this model (see
 * App\Services\ContactRequestService's docblock for the one supported
 * transition so far — creation).
 *
 * Deliberately no inverse `hasMany` relation was added to `Advertisement`
 * or `User` for this Slice — mirroring the exact existing precedent that
 * `Advertisement` has no inverse relation to `TravelerVerification` either,
 * even though `TravelerVerification::advertisement()` exists. Nothing in
 * this Slice's Service logic needs to traverse from an Advertisement/User
 * instance to its ContactRequests; every query goes directly through
 * `ContactRequest::query()`, the same pattern
 * TravelerVerificationQueryService already uses. Add the inverse
 * relation(s) only in whichever future slice actually consumes them (the
 * inbox/list UI, most likely).
 *
 * `owner_id` is a stored ownership *snapshot*, not merely a convenience
 * duplicate of `advertisement.user_id` — see the migration's own docblock
 * for why, and App\Services\ContactRequestService::request() for the one
 * place it is ever set.
 */
class ContactRequest extends Model
{
    /** @use HasFactory<\Database\Factories\ContactRequestFactory> */
    use HasFactory;

    protected $fillable = [
        'advertisement_id',
        'requester_id',
        'owner_id',
        'status',
        'expires_at',
        'accepted_at',
        'declined_at',
        'cancelled_at',
        'expired_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => ContactRequestStatus::class,
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'declined_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'expired_at' => 'datetime',
        ];
    }

    public function advertisement(): BelongsTo
    {
        return $this->belongsTo(Advertisement::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function isPending(): bool
    {
        return $this->status === ContactRequestStatus::Pending;
    }

    /**
     * Phase 13D — used by ContactRequestPolicy::viewContactDetails() and
     * the Sent Requests view to decide whether the "reveal contact
     * details" button/state applies, without duplicating this enum
     * comparison in both places.
     */
    public function isAccepted(): bool
    {
        return $this->status === ContactRequestStatus::Accepted;
    }

    /**
     * Phase 13C-1 — pure detection only, no side effect, mirroring the
     * exact same shape as Advertisement::isDueForExpiration()/
     * TravelerVerification::isDueForExpiration(): a still-`pending` row
     * whose `expires_at` has already passed, but which no scheduled sweep
     * has yet flipped to `expired` (no such sweep exists in this Slice —
     * see App\Services\ContactRequestService's docblock). Used by that
     * Service to refuse accept()/decline()/cancel() on a request that is
     * technically still `pending` in the database but no longer legally
     * actionable.
     */
    public function isDueForExpiration(): bool
    {
        return $this->isPending() && $this->expires_at !== null && $this->expires_at->isPast();
    }

    /**
     * Phase 13E — pending requests whose expires_at has passed but which
     * no sweep has yet flipped to `expired`. Mirrors the exact shape of
     * Advertisement::scopeDueForExpiration()/TravelerVerification's
     * equivalent, and the composite ['status', 'expires_at'] index the
     * Phase 13A migration already added specifically for this scope, so
     * it can be consumed by a chunked sweep without a table scan.
     */
    public function scopeDueForExpiration(Builder $query): Builder
    {
        return $query->where('status', ContactRequestStatus::Pending->value)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now());
    }
}
