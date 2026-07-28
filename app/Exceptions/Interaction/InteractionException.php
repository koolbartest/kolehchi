<?php

namespace App\Exceptions\Interaction;

use RuntimeException;

/**
 * Thrown by App\Services\InteractionService's Phase 14B/14D transition
 * methods (confirm()/cancel()/dispute()/resolveDisputeAsCompleted()/
 * resolveDisputeAsCancelled()) for every business-rule (not authorization)
 * rejection. Mirrors App\Exceptions\ContactRequest\ContactRequestException's
 * exact pattern: $reason is a stable string, intended to be used as a
 * translation key by whichever caller (Phase 14C's participant-facing
 * component, Phase 14D's staff review component) catches this — never
 * rendered to the user as-is.
 *
 * Reasons:
 *  - 'not_active': confirm/cancel/dispute attempted on an Interaction that
 *    is already completed/disputed/cancelled.
 *  - 'confirmation_exists': cancel attempted after either party has
 *    already confirmed.
 *  - 'dispute_requires_prior_confirmation': dispute attempted while
 *    neither party has confirmed yet.
 *  - 'dispute_reason_invalid': dispute_reason failed validation.
 *  - 'not_disputed': resolveDisputeAsCompleted()/resolveDisputeAsCancelled()
 *    attempted on an Interaction that is not currently `disputed` —
 *    including a dispute that was already resolved once (its status is no
 *    longer `disputed` by then), which is what makes a second resolution
 *    attempt safely rejected rather than silently re-applied.
 *
 * Unauthorized-actor rejection (not a participant for confirm/cancel/
 * dispute; not authorized staff, or a participant even if also staff, for
 * the two resolveDispute methods) is deliberately NOT one of these reasons
 * — that is an authorization decision (InteractionPolicy), not a
 * business-rule state check, and throws
 * Illuminate\Auth\Access\AuthorizationException instead, consistent with
 * how ContactRequestService already draws this same line.
 */
class InteractionException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
