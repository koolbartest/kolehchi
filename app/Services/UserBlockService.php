<?php

namespace App\Services;

use App\Enums\ContactRequestStatus;
use App\Enums\UserBlockStatus;
use App\Exceptions\UserBlock\UserBlockException;
use App\Models\ContactRequest;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 15B-A — UserBlock domain foundation. Follows the exact same
 * architecture as every other *Service class in this project: explicit
 * $actor, Gate::forUser($actor)->authorize(...) invoked *inside this
 * Service* (approved requirement — a Web/Telegram/API caller can never
 * bypass block/unblock authorization by calling this Service directly),
 * DB::transaction + lockForUpdate() re-reading rows fresh rather than
 * trusting a caller-supplied instance.
 *
 * Deliberately does NOT depend on ContactRequestService, even though
 * block() must cancel pending ContactRequests between the pair — injecting
 * ContactRequestService here would create a circular Service dependency,
 * since ContactRequestService itself depends on this class (isBlocked())
 * for its own request()/accept()/releasedContact() guards. Instead,
 * cancelPendingContactRequestsBetween() below directly transitions
 * qualifying ContactRequest rows inline, using this class's own
 * AuditLogService — a small, deliberate duplication of
 * ContactRequestService::transitionPending()'s cancellation shape, not a
 * shared call, to keep the dependency graph acyclic (approved decision).
 *
 * guardActorIsActive() independently duplicates the isActive() check
 * UserBlockPolicy already makes, for the same documented reason every
 * other *Service class in this project does: AppServiceProvider's
 * Gate::before bypasses every ability not in its
 * $selfActionSensitiveAbilities exclusion list for owner/super_admin —
 * neither 'block' nor 'unblock' is in that list.
 *
 * No phone, Telegram username, or released contact detail is ever read or
 * written by this class.
 */
class UserBlockService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    /**
     * Idempotent: if an `active` block already exists for this exact
     * (blocker, blocked) pair, returns it unchanged — writes nothing, logs
     * nothing. If a `lifted` row exists for the pair, reactivates that same
     * row (never inserts a second row — the pair is hard-unique-constrained
     * at the database level). Locks the target user's row first to
     * serialize concurrent block() calls for the same pair (mirrors
     * ContactRequestService::request()'s identical "lock the other side of
     * the relationship" idiom) — the database's own unique constraint on
     * (blocker_id, blocked_id) remains the final safety net regardless.
     *
     * @throws AuthorizationException when the actor is inactive or the
     *         target is the actor themselves
     * @throws UserBlockException with reason 'target_not_found' when the
     *         target no longer exists by the time the lock was acquired
     */
    public function block(User $actor, User $target): UserBlock
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('block', [UserBlock::class, $target]);

        return DB::transaction(function () use ($actor, $target) {
            $lockedTarget = User::query()->whereKey($target->id)->lockForUpdate()->first();

            if (! $lockedTarget) {
                throw new UserBlockException('target_not_found');
            }

            $existing = UserBlock::query()
                ->where('blocker_id', $actor->id)
                ->where('blocked_id', $lockedTarget->id)
                ->first();

            if ($existing && $existing->isActive()) {
                return $existing;
            }

            $before = $existing?->only(['status', 'blocked_at', 'unblocked_at']);

            $block = $existing ?? new UserBlock();
            $block->forceFill([
                'blocker_id' => $actor->id,
                'blocked_id' => $lockedTarget->id,
                'status' => UserBlockStatus::Active,
                'blocked_at' => now(),
                'unblocked_at' => null,
            ]);
            $block->save();

            $after = $block->only(['status', 'blocked_at', 'unblocked_at']);

            $this->auditLog->log($actor, 'user_block.created', UserBlock::class, $block->id, $before, $after);

            $this->cancelPendingContactRequestsBetween($actor, $lockedTarget);

            return $block;
        });
    }

    /**
     * Blocker-only (see this class's docblock for why no separate ownership
     * check is needed here). Idempotent: a `lifted` row (or no row at all)
     * is treated as already-unblocked for the already-lifted case — a
     * repeated unblock() call is a safe no-op. Calling unblock() when no
     * block was ever created for this pair throws 'not_blocked' rather than
     * silently succeeding, since that is not a state this method itself
     * could have produced.
     *
     * Never touches ContactRequest rows — unblocking must not restore a
     * cancelled request (approved requirement) — and never proactively
     * discloses anything; App\Services\ContactRequestService::
     * releasedContact() simply stops throwing 'blocked' on its next call
     * once isBlocked() returns false again.
     *
     * @throws AuthorizationException when the actor is inactive or the
     *         target is the actor themselves
     * @throws UserBlockException with reason 'not_blocked' when no
     *         UserBlock row exists at all for this (actor, target) pair
     */
    public function unblock(User $actor, User $target): UserBlock
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('unblock', [UserBlock::class, $target]);

        return DB::transaction(function () use ($actor, $target) {
            $locked = UserBlock::query()
                ->where('blocker_id', $actor->id)
                ->where('blocked_id', $target->id)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                throw new UserBlockException('not_blocked');
            }

            if ($locked->isLifted()) {
                return $locked;
            }

            $before = $locked->only(['status', 'unblocked_at']);

            $locked->forceFill([
                'status' => UserBlockStatus::Lifted,
                'unblocked_at' => now(),
            ]);
            $locked->save();

            $after = $locked->only(['status', 'unblocked_at']);

            $this->auditLog->log($actor, 'user_block.lifted', UserBlock::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * The single shared entry point every caller — ContactRequestService's
     * guards, and any future Web/Telegram/API surface — must use to decide
     * "are these two users blocked". Directional storage, bidirectional
     * check: true if either has an `active` block against the other.
     */
    public function isBlocked(User $a, User $b): bool
    {
        return UserBlock::query()
            ->where('status', UserBlockStatus::Active->value)
            ->where(function ($query) use ($a, $b) {
                $query->where(function ($pair) use ($a, $b) {
                    $pair->where('blocker_id', $a->id)->where('blocked_id', $b->id);
                })->orWhere(function ($pair) use ($a, $b) {
                    $pair->where('blocker_id', $b->id)->where('blocked_id', $a->id);
                });
            })
            ->exists();
    }

    /**
     * Cancels every currently-pending ContactRequest between $blocker and
     * $target (either direction), inside the caller's own transaction — see
     * this class's docblock for why this is inline rather than delegated to
     * ContactRequestService. Mirrors ContactRequestService::
     * expireDueForSystemSweep()'s exact two-phase shape: an unlocked query
     * to find candidate rows, then each row individually re-locked and
     * re-checked isPending() before writing — never trusting the candidate
     * list itself, since another process could have already transitioned a
     * row between the two reads.
     *
     * Audit actor is $blocker (not null/system) — this cancellation is a
     * direct, synchronous consequence of $blocker's own action within the
     * same transaction, not a scheduled sweep.
     */
    private function cancelPendingContactRequestsBetween(User $blocker, User $target): void
    {
        $pendingIds = ContactRequest::query()
            ->where('status', ContactRequestStatus::Pending->value)
            ->where(function ($query) use ($blocker, $target) {
                $query->where(function ($pair) use ($blocker, $target) {
                    $pair->where('requester_id', $blocker->id)->where('owner_id', $target->id);
                })->orWhere(function ($pair) use ($blocker, $target) {
                    $pair->where('requester_id', $target->id)->where('owner_id', $blocker->id);
                });
            })
            ->pluck('id');

        foreach ($pendingIds as $contactRequestId) {
            $locked = ContactRequest::query()->whereKey($contactRequestId)->lockForUpdate()->first();

            if (! $locked || ! $locked->isPending()) {
                continue;
            }

            $before = $locked->only(['status', 'cancelled_at']);

            $locked->forceFill([
                'status' => ContactRequestStatus::Cancelled,
                'cancelled_at' => now(),
            ]);
            $locked->save();

            $after = $locked->only(['status', 'cancelled_at']);

            $this->auditLog->log(
                $blocker,
                'contact_request.cancelled_due_to_block',
                ContactRequest::class,
                $locked->id,
                $before,
                $after,
            );
        }
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot manage blocks.');
        }
    }
}
