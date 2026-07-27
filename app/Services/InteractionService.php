<?php

namespace App\Services;

use App\Enums\InteractionStatus;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\User;

/**
 * Phase 14A — the sole write path for Interaction creation. Called only
 * from App\Services\ContactRequestService::accept(), inside that method's
 * own database transaction (never as a separate user-triggered action —
 * owner-approved decision). This method opens no transaction of its own;
 * it relies entirely on the caller's transaction for atomicity — if this
 * method throws, the whole transaction (including the ContactRequest's
 * transition to accepted) rolls back, so the ContactRequest reverts to
 * and remains `pending`.
 *
 * Idempotency and race safety come from two independent layers, not from
 * any locking code in this class:
 *  1. ContactRequestService::transitionPending() already re-reads and
 *     locks the ContactRequest row (lockForUpdate()) before this method is
 *     ever reached — a second, concurrent accept() attempt for the same
 *     ContactRequest always fails at that re-check (`not_pending`) before
 *     it can call this method again, so two Interaction rows for the same
 *     ContactRequest can never both be created through this path.
 *  2. firstOrCreate(), scoped by contact_request_id and backed by that
 *     column's hard unique database constraint (Phase 14A migration), is
 *     itself a safe, idempotent operation even if some future caller ever
 *     did invoke this method twice for the same ContactRequest — it
 *     returns the existing row rather than duplicating or crashing.
 *
 * No phone, Telegram username, or released contact detail is ever read or
 * written here — only status/timestamps and the owner_id/requester_id
 * snapshot copied from the ContactRequest.
 */
class InteractionService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function createFromAcceptedContactRequest(User $actor, ContactRequest $contactRequest): Interaction
    {
        $interaction = Interaction::firstOrCreate(
            ['contact_request_id' => $contactRequest->id],
            [
                'owner_id' => $contactRequest->owner_id,
                'requester_id' => $contactRequest->requester_id,
                // Explicit, not relying on the migration's DB-level
                // default: Eloquent's in-memory instance never learns a
                // column's DB-applied default value after insert unless
                // the attribute was set here or the model is refreshed —
                // status->value would otherwise throw on the object
                // returned by this same call.
                'status' => InteractionStatus::Active,
            ],
        );

        if ($interaction->wasRecentlyCreated) {
            $this->auditLog->log(
                $actor,
                'interaction.created',
                Interaction::class,
                $interaction->id,
                null,
                [
                    'contact_request_id' => $interaction->contact_request_id,
                    'status' => $interaction->status->value,
                ],
            );
        }

        return $interaction;
    }
}
