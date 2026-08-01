<?php

namespace App\Models;

use App\Enums\InteractionStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Phase 14A — domain foundation. Created automatically the instant a
 * ContactRequest transitions to `accepted`
 * (App\Services\ContactRequestService::accept(), same transaction — see
 * that method's and App\Services\InteractionService's docblocks).
 *
 * Phase 14B adds the confirm/cancel/dispute transitions themselves
 * (App\Services\InteractionService::confirm()/cancel()/dispute()) plus
 * the status helper methods below. Phase 14C adds the participant-facing
 * "My Interactions" Livewire surface. Phase 14D adds staff resolution of a
 * `disputed` Interaction — App\Services\InteractionService::
 * resolveDisputeAsCompleted()/resolveDisputeAsCancelled() — reusing the
 * existing `completed`/`cancelled` InteractionStatus values (no new enum
 * case) plus the `resolved_by`/`resolved_at`/`resolution_reason` columns
 * added by that Phase's own forward-only migration. Deliberately separate
 * from `dispute_reason` (the participant's complaint, captured at dispute
 * time) — `resolution_reason` is the staff verdict and never overwrites
 * it. A resolved Interaction never returns to `active`.
 *

 * Deliberately no inverse `hasMany` relation was added to `ContactRequest`
 * or `User` for this Slice — mirroring the exact existing precedent
 * ContactRequest itself set in Phase 13A (no inverse relation to
 * Advertisement/User either). Nothing in this Slice's Service logic needs
 * to traverse from a ContactRequest/User instance to its Interaction;
 * every query goes directly through `Interaction::query()`.
 *
 * `owner_id`/`requester_id` are stored snapshots copied from the parent
 * ContactRequest at creation time (see App\Services\InteractionService),
 * not derived on read via a join — same rationale as ContactRequest's own
 * `owner_id` column.
 *
 * No phone, Telegram username, or released contact detail is ever a
 * column or attribute on this model — Interaction is purely a
 * completion/dispute/cancellation tracker; contact details remain
 * exclusively behind App\Services\ContactRequestService::releasedContact()
 * (Phase 13D).
 */
class Interaction extends Model
{
    /** @use HasFactory<\Database\Factories\InteractionFactory> */
    use HasFactory;

    protected $fillable = [
        'contact_request_id',
        'owner_id',
        'requester_id',
        'status',
        'owner_confirmed_at',
        'requester_confirmed_at',
        'completed_at',
        'disputed_at',
        'dispute_reason',
        'cancelled_at',
        'resolved_by',
        'resolved_at',
        'resolution_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => InteractionStatus::class,
            'owner_confirmed_at' => 'datetime',
            'requester_confirmed_at' => 'datetime',
            'completed_at' => 'datetime',
            'disputed_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    public function contactRequest(): BelongsTo
    {
        return $this->belongsTo(ContactRequest::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requester_id');
    }

    /**
     * Phase 15B-A — Reports filed against this interaction (abuse/fraud/
     * impersonation/harassment/unsafe-behavior/policy-violation between the
     * two participants) — distinct from a `dispute` (disagreement about the
     * transaction itself, App\Services\InteractionService::dispute()).
     * Polymorphic — resolves via the morph map registered in
     * App\Providers\AppServiceProvider.
     */
    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    /**
     * Phase 14D — the staff member who resolved this Interaction's dispute,
     * if any. Naming mirrors TravelerVerification::reviewedBy()'s identical
     * precedent exactly.
     */
    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by');
    }

    /**
     * Phase 15C — Reviews submitted about this Interaction by either
     * participant. App\Services\ReviewService::submit() is the sole write
     * path. Up to two rows are expected and valid per Interaction — one per
     * participant — enforced by the migration's own composite unique
     * constraint on (interaction_id, reviewer_id), never a single-row
     * unique on interaction_id alone.
     */
    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    /**
     * Phase 15D-C — a second relation identical to reviews() above, pointing
     * at the same table. Eloquent's with() has no aliasing support for plain
     * (non-aggregate) relations, so App\Http\Livewire\Interactions\
     * MyInteractions::render()'s two different eager-load constraints — the
     * current user's own authored review (reviewer_id) vs. a review written
     * about them (reviewee_id) — need two distinct relation names to coexist
     * in one with([...]) call. The constraint itself is always supplied by
     * the caller; this relation is unconstrained on its own.
     */
    public function receivedReviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function isActive(): bool
    {
        return $this->status === InteractionStatus::Active;
    }

    public function isCompleted(): bool
    {
        return $this->status === InteractionStatus::Completed;
    }

    public function isDisputed(): bool
    {
        return $this->status === InteractionStatus::Disputed;
    }

    public function isCancelled(): bool
    {
        return $this->status === InteractionStatus::Cancelled;
    }

    public function hasOwnerConfirmed(): bool
    {
        return $this->owner_confirmed_at !== null;
    }

    public function hasRequesterConfirmed(): bool
    {
        return $this->requester_confirmed_at !== null;
    }
}
