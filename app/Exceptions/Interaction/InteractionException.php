<?php

namespace App\Exceptions\Interaction;

use RuntimeException;

/**
 * Thrown by App\Services\InteractionService's Phase 14B transition methods
 * (confirm()/cancel()/dispute()) for every business-rule (not
 * authorization) rejection. Mirrors
 * App\Exceptions\ContactRequest\ContactRequestException's exact pattern:
 * $reason is a stable string, intended to be used as a translation key by
 * whichever future caller (Phase 14C's Livewire component) catches this —
 * never rendered to the user as-is.
 *
 * Reasons:
 *  - 'not_active': confirm/cancel/dispute attempted on an Interaction that
 *    is already completed/disputed/cancelled.
 *  - 'confirmation_exists': cancel attempted after either party has
 *    already confirmed.
 *  - 'dispute_requires_prior_confirmation': dispute attempted while
 *    neither party has confirmed yet.
 *  - 'dispute_reason_invalid': dispute_reason failed validation.
 *
 * Unauthorized-actor rejection (not a participant) is deliberately NOT one
 * of these reasons — that is an authorization decision
 * (InteractionPolicy::confirmCompletion()/cancel()/dispute()), not a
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
