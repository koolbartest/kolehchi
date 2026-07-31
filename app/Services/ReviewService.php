<?php

namespace App\Services;

use App\Enums\ReviewStatus;
use App\Exceptions\Review\ReviewException;
use App\Models\Interaction;
use App\Models\Review;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Phase 15C — Review Domain and Submission. `submit()` is the sole write
 * path this Slice builds — no hide()/restore() moderation transition exists
 * yet (future Slice). Follows the exact same architecture as every other
 * *Service class in this project: an explicit $actor (never Auth::user()
 * implicitly), Gate::forUser($actor)->authorize(...) invoked *inside this
 * Service* (approved requirement — a Web/Telegram/API caller can never
 * bypass authorization by calling this Service directly), and a
 * DB::transaction that re-reads and locks the parent Interaction row itself
 * (lockForUpdate()) before checking legality or writing anything — never
 * trusting the caller-supplied $interaction instance for its status.
 *
 * `reviewer_id`/`reviewee_id` are never accepted as parameters — they are
 * always derived from the locked Interaction's own owner_id/requester_id
 * pair plus $actor's own id. There is structurally no parameter through
 * which a caller could name a different reviewer or reviewee, which is what
 * makes "staff cannot submit a review on behalf of a participant" true by
 * construction rather than by a check that could be forgotten.
 *
 * guardActorIsActive() independently duplicates the isActive() check
 * ReviewPolicy::submit() already makes, and guardActorIsParticipant()
 * independently duplicates ReviewPolicy::submit()'s participant check
 * *again*, against the freshly locked Interaction row this time — both for
 * the same documented reason every other *Service class in this project
 * does: AppServiceProvider's Gate::before bypasses every ability string not
 * in its $selfActionSensitiveAbilities exclusion list for owner/
 * super_admin — 'submit' is not in that list. Without guardActorIsParticipant(),
 * an owner/super_admin who is not actually a participant in this specific
 * Interaction could slip through that global bypass and submit a review
 * attributed to themselves as reviewer against two other people's
 * Interaction — exactly the "review on behalf of a participant" scenario
 * the approved requirements forbid. guardActorIsParticipant() is what
 * actually closes that gap; ReviewPolicy::submit() alone cannot, for
 * ordinary (non-owner/non-super_admin) callers it is already sufficient,
 * but the Service's own re-check is the one with teeth against the bypass.
 *
 * Concurrency/duplicate-submission safety: the parent Interaction row is
 * locked (lockForUpdate()) before the existing-Review check and the insert,
 * serializing concurrent submit() calls for the same Interaction — mirrors
 * UserBlockService::block()'s identical "lock the other side of the
 * relationship, then check-then-insert" idiom. The migration's own
 * composite unique constraint on (interaction_id, reviewer_id) remains the
 * final safety net regardless, exactly like every other pair-uniqueness
 * rule in this project.
 *
 * $rating/$body are validated (rating required/integer/between 1-5; body
 * nullable/string/max 2000) before the Interaction row is ever locked,
 * mirroring InteractionService::dispute()'s exact inline Validator::make
 * idiom. The audit log's after_json deliberately never includes $body (free
 * text the reviewer supplies) — mirrors ReportService::submit()'s identical
 * exclusion of the reporter's own free-text explanation from its own audit
 * entry.
 *
 * No phone, Telegram username, released contact detail, or identity
 * document is ever read or written by this class.
 */
class ReviewService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    /**
     * @throws AuthorizationException when the actor is inactive or is not a
     *         participant (owner or requester) of $interaction
     * @throws ReviewException with reason 'rating_invalid' or 'body_invalid'
     *         when validation fails, 'interaction_not_found' when the
     *         Interaction no longer exists by the time the lock was
     *         acquired, 'interaction_not_completed' when the locked
     *         Interaction is not currently `completed`, or
     *         'duplicate_review' when $actor already submitted a Review for
     *         this Interaction
     */
    public function submit(User $actor, Interaction $interaction, int $rating, ?string $body = null): Review
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('submit', [Review::class, $interaction]);

        $validator = Validator::make(
            ['rating' => $rating, 'body' => $body],
            [
                'rating' => ['required', 'integer', 'between:1,5'],
                'body' => ['nullable', 'string', 'max:2000'],
            ],
        );

        if ($validator->fails()) {
            throw new ReviewException($validator->errors()->has('rating') ? 'rating_invalid' : 'body_invalid');
        }

        return DB::transaction(function () use ($actor, $interaction, $rating, $body) {
            $locked = Interaction::query()->whereKey($interaction->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new ReviewException('interaction_not_found');
            }

            $this->guardActorIsParticipant($actor, $locked);

            if (! $locked->isCompleted()) {
                throw new ReviewException('interaction_not_completed');
            }

            $duplicateExists = Review::query()
                ->where('interaction_id', $locked->id)
                ->where('reviewer_id', $actor->id)
                ->exists();

            if ($duplicateExists) {
                throw new ReviewException('duplicate_review');
            }

            $revieweeId = $actor->id === $locked->owner_id ? $locked->requester_id : $locked->owner_id;

            $review = new Review();
            $review->forceFill([
                'interaction_id' => $locked->id,
                'reviewer_id' => $actor->id,
                'reviewee_id' => $revieweeId,
                'rating' => $rating,
                'body' => $body,
                'status' => ReviewStatus::Visible,
            ]);
            $review->save();

            $this->auditLog->log(
                $actor,
                'review.submitted',
                Review::class,
                $review->id,
                null,
                [
                    'interaction_id' => $review->interaction_id,
                    'reviewee_id' => $review->reviewee_id,
                    'rating' => $review->rating,
                    'status' => $review->status->value,
                ],
            );

            return $review;
        });
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot submit a review.');
        }
    }

    private function guardActorIsParticipant(User $actor, Interaction $interaction): void
    {
        if ($actor->id !== $interaction->owner_id && $actor->id !== $interaction->requester_id) {
            throw new AuthorizationException('Only interaction participants may submit a review; staff cannot submit a review on behalf of a participant.');
        }
    }
}
