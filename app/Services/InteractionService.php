<?php

namespace App\Services;

use App\Enums\InteractionStatus;
use App\Exceptions\Interaction\InteractionException;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Phase 14A — the sole write path for Interaction creation
 * (createFromAcceptedContactRequest(), called only from
 * App\Services\ContactRequestService::accept(), inside that method's own
 * database transaction — never as a separate user-triggered action). That
 * method opens no transaction of its own; it relies entirely on the
 * caller's transaction for atomicity — if it throws, the whole transaction
 * (including the ContactRequest's transition to accepted) rolls back, so
 * the ContactRequest reverts to and remains `pending`.
 *
 * Idempotency and race safety for creation come from two independent
 * layers, not from any locking code in that method:
 *  1. ContactRequestService::transitionPending() already re-reads and
 *     locks the ContactRequest row (lockForUpdate()) before that method is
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
 * Phase 14B adds the three lifecycle transitions — confirm()/cancel()/
 * dispute() — each following the exact same architecture as
 * ContactRequestService's accept()/decline()/cancel(): an explicit $actor
 * (never Auth::user() implicitly), guardActorIsActive() as an independent
 * defense-in-depth re-check (none of the confirmCompletion/cancel/dispute
 * abilities are in AppServiceProvider's $selfActionSensitiveAbilities
 * exclusion list, so a banned/suspended owner/super_admin could otherwise
 * bypass InteractionPolicy entirely through its global Gate::before
 * shortcut), Gate::forUser($actor)->authorize(...), then a DB::transaction
 * that re-reads and locks the target Interaction row itself
 * (lockForUpdate()) — never trusting the caller-supplied $interaction
 * instance for its status/confirmation state — before checking legality
 * and writing. Still no admin/staff resolution (Phase 14D) and no
 * expiration (not approved) anywhere in this class.
 *
 * No phone, Telegram username, or released contact detail is ever read or
 * written by any method here — only status/timestamps/dispute_reason and
 * the owner_id/requester_id snapshot copied from the ContactRequest at
 * creation time.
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

    /**
     * Either party (owner or requester) may confirm an active Interaction.
     * The first confirmation records only that party's own confirmation
     * timestamp; when both parties have confirmed, status becomes
     * `completed` and `completed_at` is recorded, in the same write.
     *
     * Idempotent for the calling party: if $actor's own confirmation
     * timestamp is already set (and the Interaction is still `active` —
     * i.e. the other party has not yet also confirmed), this returns the
     * locked row unchanged, writing nothing and logging nothing — a
     * duplicate/double-submitted confirm() is a safe no-op, not an error.
     * Once status is no longer `active` (including because this exact
     * confirmation already completed it), any further call — from either
     * party — throws `not_active`; see the class docblock for why the
     * legality check always runs against a freshly locked row rather than
     * the caller-supplied instance.
     *
     * Writes `interaction.confirmed` for every non-idempotent call, and an
     * additional `interaction.completed` entry when this confirmation is
     * the one that completes the Interaction — mirroring the existing
     * precedent of ContactRequestService::accept() logging both
     * `contact_request.accepted` and `interaction.created` from one call.
     *
     * @throws AuthorizationException when the actor is inactive or is not
     *         a participant (owner or requester)
     * @throws InteractionException with reason 'not_active' when the
     *         Interaction is not currently `active`
     */
    public function confirm(User $actor, Interaction $interaction): Interaction
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('confirmCompletion', $interaction);

        return DB::transaction(function () use ($actor, $interaction) {
            $locked = Interaction::query()->whereKey($interaction->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isActive()) {
                throw new InteractionException('not_active');
            }

            $isOwner = $actor->id === $locked->owner_id;
            $confirmationColumn = $isOwner ? 'owner_confirmed_at' : 'requester_confirmed_at';
            $otherAlreadyConfirmed = $isOwner ? $locked->hasRequesterConfirmed() : $locked->hasOwnerConfirmed();

            if ($locked->{$confirmationColumn} !== null) {
                return $locked;
            }

            $before = $locked->only(['status', 'owner_confirmed_at', 'requester_confirmed_at', 'completed_at']);

            $attributes = [$confirmationColumn => now()];
            $willComplete = $otherAlreadyConfirmed;

            if ($willComplete) {
                $attributes['status'] = InteractionStatus::Completed;
                $attributes['completed_at'] = now();
            }

            $locked->forceFill($attributes);
            $locked->save();

            $after = $locked->only(['status', 'owner_confirmed_at', 'requester_confirmed_at', 'completed_at']);

            $this->auditLog->log($actor, 'interaction.confirmed', Interaction::class, $locked->id, $before, $after);

            if ($willComplete) {
                $this->auditLog->log(
                    $actor,
                    'interaction.completed',
                    Interaction::class,
                    $locked->id,
                    ['status' => InteractionStatus::Active->value],
                    ['status' => $locked->status->value, 'completed_at' => $locked->completed_at],
                );
            }

            return $locked;
        });
    }

    /**
     * Either party may cancel only while the Interaction is `active` and
     * neither party has yet confirmed. Once either confirmation exists,
     * cancellation is forbidden — not idempotent, unlike confirm(): a
     * cancel() attempt after a confirmation, or on an already-terminal
     * Interaction, always throws rather than silently succeeding, since
     * "already cancelled" is never a state this method itself produced as
     * a side effect of a duplicate call the way confirm()'s per-party
     * timestamp can be.
     *
     * @throws AuthorizationException when the actor is inactive or is not
     *         a participant (owner or requester)
     * @throws InteractionException with reason 'not_active' when the
     *         Interaction is not currently `active`, or
     *         'confirmation_exists' when either party has already
     *         confirmed
     */
    public function cancel(User $actor, Interaction $interaction): Interaction
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('cancel', $interaction);

        return DB::transaction(function () use ($actor, $interaction) {
            $locked = Interaction::query()->whereKey($interaction->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isActive()) {
                throw new InteractionException('not_active');
            }

            if ($locked->hasOwnerConfirmed() || $locked->hasRequesterConfirmed()) {
                throw new InteractionException('confirmation_exists');
            }

            $before = $locked->only(['status', 'cancelled_at']);

            $locked->forceFill([
                'status' => InteractionStatus::Cancelled,
                'cancelled_at' => now(),
            ]);
            $locked->save();

            $after = $locked->only(['status', 'cancelled_at']);

            $this->auditLog->log($actor, 'interaction.cancelled', Interaction::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * Only an Interaction participant (owner or requester) may open a
     * dispute, and only once the Interaction is `active` with at least one
     * party already confirmed — i.e. the scenario the approved rules
     * describe as "after one party confirms, the other may confirm or
     * dispute." Disputing before either party has confirmed is rejected,
     * as is disputing an Interaction that is already completed/disputed/
     * cancelled. Parties cannot resolve disputes themselves — no such
     * method exists here or anywhere in this class; that is Phase 14D.
     *
     * $reason is validated (required, string, 10-1000 characters) before
     * the row is even locked, so an invalid reason never touches the
     * transaction. The validated reason is stored verbatim in
     * `dispute_reason` and in the audit log's after_json — it is dispute
     * context, not a contact detail, matching the existing precedent of
     * `advertisement.rejected` storing `rejection_reason` in its own audit
     * entry.
     *
     * @throws AuthorizationException when the actor is inactive or is not
     *         a participant (owner or requester)
     * @throws InteractionException with reason 'dispute_reason_invalid'
     *         when $reason fails validation, 'not_active' when the
     *         Interaction is not currently `active`, or
     *         'dispute_requires_prior_confirmation' when neither party has
     *         confirmed yet
     */
    public function dispute(User $actor, Interaction $interaction, string $reason): Interaction
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('dispute', $interaction);

        $validator = Validator::make(
            ['dispute_reason' => $reason],
            ['dispute_reason' => ['required', 'string', 'min:10', 'max:1000']],
        );

        if ($validator->fails()) {
            throw new InteractionException('dispute_reason_invalid');
        }

        return DB::transaction(function () use ($actor, $interaction, $reason) {
            $locked = Interaction::query()->whereKey($interaction->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isActive()) {
                throw new InteractionException('not_active');
            }

            if (! $locked->hasOwnerConfirmed() && ! $locked->hasRequesterConfirmed()) {
                throw new InteractionException('dispute_requires_prior_confirmation');
            }

            $before = $locked->only(['status', 'disputed_at', 'dispute_reason']);

            $locked->forceFill([
                'status' => InteractionStatus::Disputed,
                'disputed_at' => now(),
                'dispute_reason' => $reason,
            ]);
            $locked->save();

            $after = $locked->only(['status', 'disputed_at', 'dispute_reason']);

            $this->auditLog->log($actor, 'interaction.disputed', Interaction::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot act on an interaction.');
        }
    }
}
