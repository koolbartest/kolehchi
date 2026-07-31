<?php

namespace App\Exceptions\Review;

use RuntimeException;

/**
 * Thrown by App\Services\ReviewService::submit() for every business-rule
 * (not authorization) rejection. Mirrors
 * App\Exceptions\Report\ReportException's exact pattern: $reason is a
 * stable string, intended to be used as a translation key by whichever
 * future caller (a Livewire component, an API controller) catches this —
 * never rendered to the user as-is.
 *
 * Reasons:
 *  - 'interaction_not_found': the parent Interaction no longer exists by
 *    the time the lock was acquired — a genuine check-then-act race, never
 *    a way to enumerate ids (the caller must already hold a concrete,
 *    previously-visible Interaction instance before submit() is ever
 *    called).
 *  - 'interaction_not_completed': the locked Interaction's status is not
 *    currently `completed` — a Review may only ever be submitted against a
 *    completed Interaction (Interaction::isCompleted()).
 *  - 'duplicate_review': $actor already has a Review row for this exact
 *    Interaction. Backstopped by the migration's own composite unique
 *    constraint on (interaction_id, reviewer_id) — this check is the
 *    application-layer half of that defense-in-depth pairing, the same
 *    idiom used throughout this project (UserBlock's (blocker_id,
 *    blocked_id), Report's (reporter_id, reportable_type, reportable_id,
 *    status)).
 *  - 'rating_invalid': $rating failed `between:1,5` validation.
 *  - 'body_invalid': the optional $body exceeded the safe length limit.
 *
 * Also thrown by ReviewService's staff moderation transitions
 * (hide()/restore()), added in the Review Staff Moderation Slice:
 *  - 'not_visible': hide() attempted on a Review that is not currently
 *    `visible` — including a Review that is already `hidden` (hiding an
 *    already-hidden Review fails safely rather than silently re-applying),
 *    and the check-then-act race where the row no longer exists by the time
 *    the lock was acquired (folded into this same reason, not a separate
 *    'not_found' — mirrors ReportService::transitionAsStaff()'s identical
 *    "row missing or wrong state, same reason" idiom, since a Review row is
 *    never deleted in this project).
 *  - 'not_hidden': restore() attempted on a Review that is not currently
 *    `hidden` (i.e. already `visible`, or the row no longer exists) — the
 *    same "restoring a visible Review fails safely" requirement.
 *  - 'hidden_reason_invalid': hide()'s $reason failed `required|max:1000`
 *    validation. Unlike Report's staff-authored $resolutionNotes (validated
 *    only in the Livewire component, since "the caller is always trusted
 *    staff") or TravelerVerificationService::reject()'s identical
 *    caller-validates convention, hide()'s reason is validated *inside*
 *    ReviewService itself — a deliberate deviation, because "hide action
 *    with required moderation reason" is an approved authoritative business
 *    rule for this domain, not merely UI polish, so it must hold even if a
 *    future non-UI caller (API, Telegram) ever calls hide() directly.
 *
 * Unauthorized-actor rejection (not an Interaction participant; staff
 * attempting to submit on behalf of a participant; a non-staff actor
 * attempting to hide/restore) is deliberately NOT one of these reasons —
 * that is an authorization decision (ReviewPolicy plus, for submit() only,
 * ReviewService's own independent participant guard — see that class's
 * docblock for why both exist), and throws
 * Illuminate\Auth\Access\AuthorizationException instead, consistent with how
 * every other Policy/Service pairing in this project already draws this
 * same line.
 */
class ReviewException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
