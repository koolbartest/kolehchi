<?php

namespace App\Models;

use App\Enums\ReviewStatus;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * Phase 15C-A — Review domain foundation only. No write path
 * (App\Services\ReviewService) exists yet — that is Phase 15C-B. No
 * authorization (App\Policies\ReviewPolicy) or business-rule exception
 * (App\Exceptions\Review\ReviewException) exists yet either; both are
 * deliberately out of scope for this Slice.
 *
 * `reviewer_id`/`reviewee_id` are always the parent Interaction's own
 * `owner_id`/`requester_id` pair in one order or the other — see the
 * migration's own docblock for the full delete-behavior and uniqueness
 * rationale.
 *
 * No phone, Telegram username, released contact detail, or identity
 * document is ever a column or attribute on this model — `body` is free
 * text the reviewer supplies about the completed Interaction, not contact
 * information.
 */
class Review extends Model
{
    /** @use HasFactory<\Database\Factories\ReviewFactory> */
    use HasFactory;

    protected $fillable = [
        'interaction_id',
        'reviewer_id',
        'reviewee_id',
        'rating',
        'body',
        'status',
        'hidden_by',
        'hidden_at',
        'hidden_reason',
    ];

    protected function casts(): array
    {
        return [
            'status' => ReviewStatus::class,
            'hidden_at' => 'datetime',
        ];
    }

    public function interaction(): BelongsTo
    {
        return $this->belongsTo(Interaction::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public function reviewee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewee_id');
    }

    public function hiddenBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hidden_by');
    }

    /**
     * Phase 15D-A — Reports filed against this Review by its own reviewee
     * (App\Policies\ReportPolicy::canReportReview() — only the reviewee may
     * report a Review). Polymorphic — resolves via the morph map registered
     * in App\Providers\AppServiceProvider. Mirrors
     * App\Models\Interaction::reports()'s identical shape.
     */
    public function reports(): MorphMany
    {
        return $this->morphMany(Report::class, 'reportable');
    }

    public function isVisible(): bool
    {
        return $this->status === ReviewStatus::Visible;
    }

    public function isHidden(): bool
    {
        return $this->status === ReviewStatus::Hidden;
    }
}
