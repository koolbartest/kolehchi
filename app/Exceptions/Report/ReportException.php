<?php

namespace App\Exceptions\Report;

use RuntimeException;

/**
 * Thrown by App\Services\ReportService::submit() for every business-rule
 * (not authorization) rejection. Mirrors
 * App\Exceptions\ContactRequest\ContactRequestException's exact pattern:
 * $reason is a stable string, intended to be used as a translation key by
 * whichever future caller (Phase 15B-B's Livewire component, a future API
 * controller) catches this — never rendered to the user as-is.
 *
 * Reasons:
 *  - 'reportable_not_found': the target row (User/Advertisement/Interaction)
 *    no longer exists by the time the lock was acquired — a genuine
 *    check-then-act race, never a way to enumerate ids (the caller must
 *    already hold a concrete, previously-visible target instance before
 *    submit() is ever called).
 *  - 'duplicate_open_report': the same reporter already has an `open` or
 *    `under_review` report against this exact target. A prior `resolved`/
 *    `dismissed` report against the same target does not trigger this.
 *  - 'explanation_invalid': the optional $explanation exceeded the safe
 *    length limit.
 *
 * Phase 15B-C — also thrown by ReportService's staff moderation transitions
 * (markUnderReview()/resolve()/dismiss()):
 *  - 'not_open': markUnderReview() attempted on a report that is not
 *    currently `open` (already under_review, or already terminal).
 *  - 'not_actionable': resolve()/dismiss() attempted on a report that is
 *    already `resolved` or `dismissed` — a terminal report can never
 *    transition again, from either method.
 *
 * Unauthorized-target rejection (self-report; reporting an
 * Advertisement/Interaction the actor has no standing on) is deliberately
 * NOT one of these reasons — that is an authorization decision
 * (ReportPolicy), not a business-rule state check, and throws
 * Illuminate\Auth\Access\AuthorizationException instead, consistent with how
 * every other Policy in this project already draws this same line.
 */
class ReportException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
