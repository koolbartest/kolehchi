<?php

namespace App\Services;

use App\Jobs\NotifyTravelerVerificationApplicantJob;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * Phase 2 Slice 10A — single entry point for the Registered Traveler
 * workflow (register/approve/reject/cancel), following the same
 * architecture as AdvertisementService (see its docblock): every method
 * takes an explicit $actor (never Auth::user()), authorizes via
 * Gate::forUser($actor), and logs every mutation through the existing
 * AuditLogService.
 *
 * guardActorIsActive() independently duplicates the isActive() check
 * before every Gate call, for the same documented reason as
 * AdvertisementService::guardActorIsActive(): AppServiceProvider's
 * Gate::before bypasses every ability for owner/super_admin except a fixed
 * list of self-action-sensitive ability names, and none of this service's
 * ability names (create/approve/reject/cancel) are on that list. Without
 * this independent guard, a banned/suspended owner or super_admin could
 * still act here through that global bypass.
 *
 * No automatic approval: register() always starts a record as `pending`,
 * regardless of any advertisement link — an explicit approved product
 * decision for this slice.
 */
class TravelerVerificationService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    public function register(User $actor, array $data): TravelerVerification
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('create', TravelerVerification::class);

        $this->guardAdvertisementReference($actor, $data['advertisement_id'] ?? null);

        return DB::transaction(function () use ($actor, $data) {
            $verification = new TravelerVerification($this->onlyMaterialFields($data));

            $verification->forceFill([
                'user_id' => $actor->id,
                'status' => TravelerVerification::STATUS_PENDING,
            ]);

            $verification->save();

            $this->auditLog->log(
                $actor,
                'traveler_verification.registered',
                TravelerVerification::class,
                $verification->id,
                null,
                ['status' => $verification->status, 'advertisement_id' => $verification->advertisement_id],
            );

            return $verification;
        });
    }

    public function approve(User $actor, TravelerVerification $verification): TravelerVerification
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('approve', $verification);

        if (! $verification->isPending()) {
            throw new RuntimeException('Only a pending traveler verification can be approved.');
        }

        $verification = $this->transitionAsStaff($actor, $verification, 'traveler_verification.approved', [
            'status' => TravelerVerification::STATUS_APPROVED,
            'rejection_reason' => null,
        ], function (TravelerVerification $locked): void {
            if (! $locked->isPending()) {
                throw new RuntimeException('Only a pending traveler verification can be approved.');
            }
        });

        // Phase 16C: personal Telegram DM to the applicant, dispatched only
        // after transitionAsStaff()'s own transaction has already committed.
        // See App\Jobs\NotifyTravelerVerificationApplicantJob's own docblock
        // for the full fail-open/uniqueness/privacy guarantees.
        NotifyTravelerVerificationApplicantJob::dispatch($verification->id, 'approved');

        return $verification;
    }

    public function reject(User $actor, TravelerVerification $verification, ?string $reason = null): TravelerVerification
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('reject', $verification);

        if (! $verification->isPending()) {
            throw new RuntimeException('Only a pending traveler verification can be rejected.');
        }

        $verification = $this->transitionAsStaff($actor, $verification, 'traveler_verification.rejected', [
            'status' => TravelerVerification::STATUS_REJECTED,
            'rejection_reason' => $reason,
        ], function (TravelerVerification $locked): void {
            if (! $locked->isPending()) {
                throw new RuntimeException('Only a pending traveler verification can be rejected.');
            }
        });

        NotifyTravelerVerificationApplicantJob::dispatch($verification->id, 'rejected');

        return $verification;
    }

    /**
     * Slice 10B-1 — reviewer-only manual expiration. Only from `approved`:
     * this does not enforce isDueForExpiration()/scopeDueForExpiration()
     * (no sweep Command exists yet in this slice), so a reviewer may expire
     * an approved registration ahead of the automatic due date if needed.
     */
    public function expire(User $actor, TravelerVerification $verification): TravelerVerification
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('expire', $verification);

        if (! $verification->isApproved()) {
            throw new RuntimeException('Only an approved traveler verification can be expired.');
        }

        return $this->transitionAsStaff($actor, $verification, 'traveler_verification.expired', [
            'status' => TravelerVerification::STATUS_EXPIRED,
        ], function (TravelerVerification $locked): void {
            if (! $locked->isApproved()) {
                throw new RuntimeException('Only an approved traveler verification can be expired.');
            }
        });
    }

    /**
     * Owner or staff. Allowed from pending or approved — not from
     * rejected/expired/cancelled, which are already terminal.
     */
    public function cancel(User $actor, TravelerVerification $verification): TravelerVerification
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('cancel', $verification);

        if (! $verification->isPending() && ! $verification->isApproved()) {
            throw new RuntimeException('Only a pending or approved traveler verification can be cancelled.');
        }

        $isStaffAction = $actor->id !== $verification->user_id;

        return DB::transaction(function () use ($actor, $verification, $isStaffAction) {
            $before = $verification->only(['status', 'reviewed_by', 'reviewed_at']);

            $attributes = ['status' => TravelerVerification::STATUS_CANCELLED];

            if ($isStaffAction) {
                $attributes['reviewed_by'] = $actor->id;
                $attributes['reviewed_at'] = now();
            }

            $verification->forceFill($attributes)->save();

            $after = $verification->only(['status', 'reviewed_by', 'reviewed_at']);

            $this->auditLog->log($actor, 'traveler_verification.cancelled', TravelerVerification::class, $verification->id, $before, $after);

            return $verification;
        });
    }

    /**
     * Shared core of approve()/reject()/expire(): forceFill + audit in a
     * transaction, mirroring AdvertisementService::transitionAsModerator().
     *
     * Phase 20 hardening (مورد 11.2) — همان رفع اشکال 11.1 در
     * AdvertisementService::transitionAsModerator(), اینجا هم اعمال شد:
     * پیش‌شرط هر اقدام قبلاً فقط یک‌بار، روی نسخه Unlocked ای که Caller
     * از قبل در اختیار داشت، بررسی می‌شد و این متد بدون Lock/Re-check
     * دیگری مستقیم می‌نوشت. دو تصمیم Staff هم‌زمان روی همان ردیف
     * می‌توانستند هر دو از پیش‌شرط عبور کنند و دومی بی‌سروصدا نتیجه
     * اولی را Overwrite کند. اکنون ردیف با lockForUpdate() تازه خوانده
     * می‌شود و $preconditionCheck (همان شرطی که Caller از قبل بیرون از
     * Transaction بررسی کرده) دوباره روی نسخه Locked اجرا می‌شود.
     */
    private function transitionAsStaff(User $actor, TravelerVerification $verification, string $action, array $attributes, \Closure $preconditionCheck): TravelerVerification
    {
        return DB::transaction(function () use ($actor, $verification, $action, $attributes, $preconditionCheck) {
            $locked = TravelerVerification::query()->whereKey($verification->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new RuntimeException('Traveler verification no longer exists.');
            }

            $preconditionCheck($locked);

            $trackedKeys = array_merge(array_keys($attributes), ['reviewed_by', 'reviewed_at']);
            $before = $locked->only($trackedKeys);

            $locked->forceFill($attributes + [
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            $after = $locked->only($trackedKeys);

            $this->auditLog->log($actor, $action, TravelerVerification::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    private function onlyMaterialFields(array $data): array
    {
        return array_intersect_key($data, array_flip(TravelerVerification::MATERIAL_FIELDS));
    }

    /**
     * Read-only checks against Advertisement — does not modify
     * AdvertisementService/AdvertisementPolicy/AdvertisementQueryService/
     * the Advertisement model in any way. Guards against an
     * invalid/dangling FK before insert, and — since this link is what
     * AdvertisementEligibilityService::ensureTravelerApprovable() later
     * trusts as the sole per-advertisement authorization boundary — also
     * against a caller attaching a verification to an advertisement that
     * isn't theirs, or isn't even a traveler-type ad. advertisement_id is
     * client-suppliable input (web form field / API body), so it is never
     * trusted without these checks, in either submission path.
     */
    private function guardAdvertisementReference(User $actor, mixed $advertisementId): void
    {
        if ($advertisementId === null) {
            return;
        }

        $advertisement = Advertisement::query()->find($advertisementId);

        if (! $advertisement
            || $advertisement->user_id !== $actor->id
            || $advertisement->type !== Advertisement::TYPE_TRAVELER
        ) {
            throw new RuntimeException('Invalid advertisement reference.');
        }
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot manage traveler verifications.');
        }
    }
}
