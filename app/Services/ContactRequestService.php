<?php

namespace App\Services;

use App\Enums\ContactRequestStatus;
use App\Exceptions\ContactRequest\ContactRequestException;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Profile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 13A — Contact Request domain foundation (`request()`, the `pending`
 * creation). Phase 13C-1 adds the three lifecycle transitions — accept(),
 * decline(), cancel() — still with no contact-detail release, no
 * Interaction creation, no notification, and no Controller/Livewire/API/
 * Telegram surface calling any of them yet. Follows the exact same
 * architecture already established by
 * AdvertisementService/TravelerVerificationService: every method takes an
 * explicit $actor (never Auth::user() implicitly, so any future non-web
 * caller — API, Telegram — can use it identically), authorizes via
 * Gate::forUser($actor), and never writes contact information anywhere
 * (there is none to write — this table has no phone/Telegram column at
 * all).
 *
 * guardActorIsActive() independently duplicates the isActive() check every
 * ContactRequestPolicy ability already makes, for the exact same documented
 * reason AdvertisementService::guardActorIsActive() and
 * TravelerVerificationService::guardActorIsActive() already do:
 * AppServiceProvider's Gate::before bypasses every ability string not in
 * its $selfActionSensitiveAbilities exclusion list for owner/super_admin,
 * regardless of Policy/model — none of 'create'/'accept'/'decline'/'cancel'
 * is in that list, so without this independent guard a banned/suspended
 * owner/super_admin could act through that global bypass alone.
 *
 * accept()/decline()/cancel() share a private transitionPending() helper —
 * mirroring AdvertisementService::transitionAsModerator()/
 * TravelerVerificationService::transitionAsStaff() — which re-reads and
 * locks the target ContactRequest row itself (`lockForUpdate()`) inside the
 * transaction, never trusting the caller-supplied $contactRequest instance
 * for its status/expiry. This both serializes two concurrent transition
 * attempts on the same row (the second call's lock waits for the first
 * call's transaction to commit, then re-reads the now-no-longer-`pending`
 * row and throws instead of double-transitioning) and rejects a request
 * that is still `pending` in the database but whose `expires_at` has
 * already passed — no scheduled sweep exists yet to flip such rows to
 * `expired` (that is explicitly deferred, not part of this Slice).
 *
 * Phase 15B-A — request()/accept()/releasedContact() each independently
 * re-check UserBlockService::isBlocked() between the two users involved,
 * throwing ContactRequestException('blocked') if either has blocked the
 * other — the same defense-in-depth idiom as guardActorIsActive(), so a
 * stale UI (or a Web/Telegram/API caller bypassing any Policy-level check
 * entirely) can never create/accept a request or read released contact
 * details between two blocked users. accept()'s check uses
 * $contactRequest->owner_id/requester_id directly rather than a fresh lock
 * — safe because those two columns are immutable snapshots set once at
 * creation (see ContactRequest's own docblock) and never change afterward,
 * so no race exists for reading them specifically before the transaction
 * opens. Blocking never affects decline()/cancel() (approved scope) and
 * never affects an already-`accepted` request or its Interaction.
 * App\Services\UserBlockService is injected for isBlocked() only — this
 * class never delegates pending-request cancellation to it or vice versa
 * (see that class's own docblock for why: injecting each Service into the
 * other would be a circular dependency Laravel's container cannot resolve).
 */
class ContactRequestService
{
    public function __construct(
        private readonly AuditLogService $auditLog,
        private readonly InteractionService $interactions,
        private readonly UserBlockService $userBlocks,
    ) {
    }

    /**
     * Phase 13A's only transition. Legality and concurrency are both
     * enforced by re-reading the target Advertisement fresh under
     * `lockForUpdate()` inside the transaction — never trusting the
     * $advertisement instance the caller passed in — mirroring
     * AdvertisementService::expireDueForSystemSweep()'s identical
     * lock-then-recheck idiom. Locking the *Advertisement* row (not the
     * ContactRequest table, where a "does a pending row exist" check has
     * nothing to lock onto if the answer is currently "no") is what
     * actually serializes two concurrent request() calls for the same
     * (advertisement, requester) pair: the second call's lockForUpdate()
     * blocks until the first's transaction commits, and only then runs its
     * own duplicate-pending-request check — by which point the first
     * call's newly-created row is visible (a locking read always reads the
     * latest committed data, regardless of isolation level), so the second
     * call correctly detects the duplicate and throws instead of creating
     * a second pending row. No unique database constraint exists or is
     * needed for this guarantee (see the migration's own docblock for why
     * one would be actively wrong here).
     *
     * `owner_id` is derived exclusively from `$lockedAdvertisement->user_id`
     * here — never accepted as a parameter, and there is no code path by
     * which caller-supplied data could ever reach it. `expires_at` is
     * likewise always this method's own calculateExpiresAt() result, never
     * caller-supplied.
     *
     * Self-request ("cannot request contact for your own advertisement")
     * is enforced by ContactRequestPolicy::create() (an authorization
     * decision), not here — this method has no separate check for it.
     *
     * @throws AuthorizationException when the actor is inactive or is
     *         requesting contact for their own advertisement
     * @throws ContactRequestException when the advertisement is no longer
     *         eligible (not found / not published / expired) or a pending
     *         request from this requester for this advertisement already
     *         exists
     */
    public function request(User $requester, Advertisement $advertisement): ContactRequest
    {
        $this->guardActorIsActive($requester);

        Gate::forUser($requester)->authorize('create', [ContactRequest::class, $advertisement]);

        return DB::transaction(function () use ($requester, $advertisement) {
            $lockedAdvertisement = Advertisement::query()->whereKey($advertisement->id)->lockForUpdate()->first();

            if (! $lockedAdvertisement) {
                throw new ContactRequestException('advertisement_not_found');
            }

            if (! $lockedAdvertisement->isPubliclyVisible()) {
                throw new ContactRequestException('advertisement_not_available');
            }

            $this->guardNotBlocked($requester, $lockedAdvertisement->user_id);

            $duplicatePendingExists = ContactRequest::query()
                ->where('advertisement_id', $lockedAdvertisement->id)
                ->where('requester_id', $requester->id)
                ->where('status', ContactRequestStatus::Pending->value)
                ->exists();

            if ($duplicatePendingExists) {
                throw new ContactRequestException('duplicate_pending_request');
            }

            $contactRequest = new ContactRequest();
            $contactRequest->forceFill([
                'advertisement_id' => $lockedAdvertisement->id,
                'requester_id' => $requester->id,
                'owner_id' => $lockedAdvertisement->user_id,
                'status' => ContactRequestStatus::Pending,
                'expires_at' => $this->calculateExpiresAt(),
            ]);
            $contactRequest->save();

            $this->auditLog->log(
                $requester,
                'contact_request.created',
                ContactRequest::class,
                $contactRequest->id,
                null,
                [
                    'advertisement_id' => $contactRequest->advertisement_id,
                    'owner_id' => $contactRequest->owner_id,
                    'status' => $contactRequest->status->value,
                ],
            );

            return $contactRequest;
        });
    }

    /**
     * Owner-only. Does not reveal or return phone/Telegram details — that
     * remains exclusively Phase 13D's releasedContact() gate.
     *
     * Phase 14A — also creates the corresponding Interaction, inside this
     * same database transaction (see InteractionService::
     * createFromAcceptedContactRequest()'s docblock for the full
     * atomicity/idempotency/race-safety guarantees). If Interaction
     * creation throws for any reason, the entire transaction rolls back —
     * including this method's own ContactRequest transition — so the
     * ContactRequest reverts to and remains `pending`, never left
     * "accepted with no Interaction." Interaction creation is never
     * triggered from anywhere else; accepting a request is the sole
     * trigger (owner-approved decision).
     *
     * @throws AuthorizationException when the actor is inactive or is not
     *         the advertisement owner
     * @throws ContactRequestException with reason 'not_pending' when the
     *         request has already transitioned (accepted/declined/
     *         cancelled/expired), or 'expired' when it is still `pending`
     *         but its `expires_at` has already passed
     */
    public function accept(User $actor, ContactRequest $contactRequest): ContactRequest
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('accept', $contactRequest);

        $this->guardNotBlocked($actor, $contactRequest->requester_id);

        return DB::transaction(function () use ($actor, $contactRequest) {
            $accepted = $this->transitionPending(
                $actor, $contactRequest, ContactRequestStatus::Accepted, 'accepted_at', 'contact_request.accepted',
            );

            $this->interactions->createFromAcceptedContactRequest($actor, $accepted);

            return $accepted;
        });
    }

    /**
     * Owner-only. See accept()'s docblock for the shared transition
     * guarantees.
     *
     * @throws AuthorizationException when the actor is inactive or is not
     *         the advertisement owner
     * @throws ContactRequestException with reason 'not_pending' or 'expired'
     */
    public function decline(User $actor, ContactRequest $contactRequest): ContactRequest
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('decline', $contactRequest);

        return $this->transitionPending(
            $actor, $contactRequest, ContactRequestStatus::Declined, 'declined_at', 'contact_request.declined',
        );
    }

    /**
     * Requester-only. See accept()'s docblock for the shared transition
     * guarantees.
     *
     * @throws AuthorizationException when the actor is inactive or is not
     *         the requester
     * @throws ContactRequestException with reason 'not_pending' or 'expired'
     */
    public function cancel(User $actor, ContactRequest $contactRequest): ContactRequest
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('cancel', $contactRequest);

        return $this->transitionPending(
            $actor, $contactRequest, ContactRequestStatus::Cancelled, 'cancelled_at', 'contact_request.cancelled',
        );
    }

    /**
     * Phase 13D — the sole gateway for reading an accepted request's
     * permitted contact details. Requester-only, accepted-only (enforced
     * by ContactRequestPolicy::viewContactDetails(), not here). The owner
     * is never granted a new access path by this method — they continue
     * to see their own phone/Telegram on their own profile page
     * (App\Http\Livewire\Profile\EditProfile) exactly as before.
     *
     * Disclosure honours the owner's own Profile privacy preference
     * (show_phone/show_telegram/contact_preference — stored since Phase 1
     * but never consumed by anything until now): a channel is only ever
     * returned if the owner both switched that channel on AND selected it
     * in contact_preference AND actually has a value for it. This is
     * deliberately conservative — if the two settings ever disagree
     * (e.g. contact_preference says 'phone' but show_phone is somehow
     * false), nothing is disclosed for that channel rather than guessing.
     *
     * No audit log is written for this read — mirrors the rest of this
     * codebase, where only state-changing transitions are audited, never
     * reads.
     *
     * @throws AuthorizationException when the actor is inactive, is not
     *         the requester, or the request has not been accepted
     * @return array{phone: ?string, telegram_username: ?string}
     */
    public function releasedContact(User $actor, ContactRequest $contactRequest): array
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('viewContactDetails', $contactRequest);

        $this->guardNotBlocked($actor, $contactRequest->owner_id);

        $owner = User::query()->with('profile')->find($contactRequest->owner_id);
        $profile = $owner?->profile;

        $allowPhone = $profile
            && $profile->show_phone
            && in_array($profile->contact_preference, [Profile::CONTACT_PHONE, Profile::CONTACT_BOTH], true);

        $allowTelegram = $profile
            && $profile->show_telegram
            && in_array($profile->contact_preference, [Profile::CONTACT_TELEGRAM, Profile::CONTACT_BOTH], true);

        return [
            'phone' => $allowPhone ? $owner->phone : null,
            'telegram_username' => $allowTelegram ? $owner->telegram_username : null,
        ];
    }

    /**
     * Phase 13E — the sole write path for the scheduled expiration sweep
     * (App\Console\Commands\ExpireContactRequestsCommand). Mirrors
     * AdvertisementService::expireDueForSystemSweep() exactly: no actor
     * (this is a system/scheduled action, not a user decision — the
     * audit log records actor=null, the same convention every other
     * auto-expiration sweep in this codebase already follows), re-reads
     * and locks the target row itself (`lockForUpdate()`) inside the
     * transaction rather than trusting the caller-supplied
     * $contactRequest instance, and re-checks isDueForExpiration() after
     * acquiring the lock before writing anything.
     *
     * This re-check after the lock is what makes the method idempotent
     * and safe against every race the command's chunked, possibly
     * overlapping-with-a-manual-run sweep could hit: if another process
     * already transitioned this row (accepted/declined/cancelled it, or
     * a previous/concurrent sweep already expired it) between the
     * command reading it via scopeDueForExpiration() and this method
     * acquiring the lock, isDueForExpiration() now returns false (the
     * status is no longer `pending`) and this method returns null
     * without writing or logging anything — never re-expires an
     * already-expired row, never overwrites a winning accept/decline/
     * cancel. The command distinguishes "expired this call" from
     * "skipped, already handled" by this null vs non-null return, exactly
     * like the Advertisement sweep's Expired/Skipped counters.
     *
     * Sets `expired_at` in addition to `status` — unlike Advertisement/
     * TravelerVerification (which have no dedicated auto-expiration
     * timestamp column), `contact_requests.expired_at` already exists on
     * this table (Phase 13A) and was simply never populated by any code
     * path until now; this completes that existing column exactly the
     * same way accepted_at/declined_at/cancelled_at are each populated by
     * transitionPending(), not a new column or migration.
     *
     * Never reads or writes phone/Telegram — there is nothing to disclose
     * for an expiring request, and this method never touches the owner/
     * requester User rows at all.
     *
     * @return ContactRequest|null the now-expired row, or null if it was
     *         no longer eligible by the time the lock was acquired
     *         (already transitioned by something else, or not actually
     *         due) — the command counts this as "skipped", not a failure
     */
    public function expireDueForSystemSweep(ContactRequest $contactRequest): ?ContactRequest
    {
        return DB::transaction(function () use ($contactRequest) {
            $locked = ContactRequest::query()->whereKey($contactRequest->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isDueForExpiration()) {
                return null;
            }

            $before = $locked->only(['status']);

            $locked->forceFill([
                'status' => ContactRequestStatus::Expired,
                'expired_at' => now(),
            ]);
            $locked->save();

            $after = $locked->only(['status']);

            $this->auditLog->log(null, 'contact_request.auto_expired', ContactRequest::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * Shared by accept()/decline()/cancel() — see the class docblock for
     * why the row is re-read and locked here rather than trusting the
     * caller-supplied $contactRequest. Sets only the given status and its
     * single corresponding timestamp column; every other column is left
     * untouched.
     */
    private function transitionPending(
        User $actor,
        ContactRequest $contactRequest,
        ContactRequestStatus $newStatus,
        string $timestampColumn,
        string $auditAction,
    ): ContactRequest {
        return DB::transaction(function () use ($actor, $contactRequest, $newStatus, $timestampColumn, $auditAction) {
            $locked = ContactRequest::query()->whereKey($contactRequest->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isPending()) {
                throw new ContactRequestException('not_pending');
            }

            if ($locked->isDueForExpiration()) {
                throw new ContactRequestException('expired');
            }

            $before = ['status' => $locked->status->value, $timestampColumn => $locked->{$timestampColumn}];

            $locked->forceFill([
                'status' => $newStatus,
                $timestampColumn => now(),
            ]);
            $locked->save();

            $this->auditLog->log(
                $actor,
                $auditAction,
                ContactRequest::class,
                $locked->id,
                $before,
                ['status' => $locked->status->value, $timestampColumn => $locked->{$timestampColumn}],
            );

            return $locked;
        });
    }

    /**
     * Uses the project's normal default timezone (no explicit timezone
     * handling — CarbonImmutable::now() already resolves to
     * config('app.timezone'), the same convention every other date
     * calculation in this project already relies on).
     */
    private function calculateExpiresAt(): CarbonImmutable
    {
        $days = (int) config('koolbar.contact_requests.expiration_days', 7);

        return CarbonImmutable::now()->addDays($days);
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot request contact.');
        }
    }

    /**
     * Phase 15B-A — independent re-check for every ContactRequest action
     * that creates a new connection or discloses contact details between
     * two specific users (see this class's own docblock for exactly which
     * methods call this and why). A missing $otherUserId (a genuine
     * check-then-act race — the other user's row was deleted between the
     * caller resolving it and this check running) is treated as "not
     * blocked" rather than an error: there is no block to enforce against a
     * user who no longer exists, and the surrounding method's own
     * not-found/expired checks are what actually guard that case.
     */
    private function guardNotBlocked(User $actor, int $otherUserId): void
    {
        $other = User::query()->find($otherUserId);

        if ($other && $this->userBlocks->isBlocked($actor, $other)) {
            throw new ContactRequestException('blocked');
        }
    }
}
