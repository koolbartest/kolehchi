<?php

namespace App\Services;

use App\Enums\ContactRequestStatus;
use App\Exceptions\ContactRequest\ContactRequestException;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 13A — Contact Request domain foundation. Only `request()` (the
 * `pending` creation) exists so far — no accept/decline/cancel/expire
 * transition, no contact-detail release, and no Controller/Livewire/API/
 * Telegram surface calls this yet. Follows the exact same architecture
 * already established by AdvertisementService/TravelerVerificationService:
 * every method takes an explicit $actor (never Auth::user() implicitly,
 * so any future non-web caller — API, Telegram — can use it identically),
 * authorizes via Gate::forUser($actor), and never writes contact
 * information anywhere (there is none to write — this table has no phone/
 * Telegram column at all).
 *
 * guardActorIsActive() independently duplicates the isActive() check
 * ContactRequestPolicy::create() already makes, for the exact same
 * documented reason AdvertisementService::guardActorIsActive() and
 * TravelerVerificationService::guardActorIsActive() already do:
 * AppServiceProvider's Gate::before bypasses every ability string not in
 * its $selfActionSensitiveAbilities exclusion list for owner/super_admin,
 * regardless of Policy/model — 'create' is not in that list, so without
 * this independent guard a banned/suspended owner/super_admin could
 * request contact through that global bypass alone.
 */
class ContactRequestService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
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
}
