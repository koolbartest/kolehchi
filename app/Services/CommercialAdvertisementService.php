<?php

namespace App\Services;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementStatus;
use App\Enums\CommercialAdvertisementType;
use App\Exceptions\CommercialAdvertisement\CommercialAdvertisementException;
use App\Models\CommercialAdvertisement;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Enum;

/**
 * Phase 18B — write side for the Commercial Advertisement (sponsor
 * placement) domain. Follows the same architecture as
 * App\Services\ReportService (its closest precedent in this project — a
 * single-actor-type, no-Telegram, no-owner-branch domain): an explicit
 * $actor (never Auth::user() implicitly), Gate::forUser($actor)->
 * authorize(...) invoked *inside* this Service (never left to the caller —
 * so a future Livewire/API caller can never bypass authorization by calling
 * this Service directly), guardActorIsActive() as an independent,
 * intentionally-duplicated check (AppServiceProvider's Gate::before
 * bypasses every ability string not in its own exclusion list for
 * owner/super_admin — the same documented reason every other *Service
 * class in this project keeps this guard), and every transition
 * re-reading + locking (`lockForUpdate()`) the target row fresh inside its
 * own DB::transaction before writing anything.
 *
 * There is no owner-facing path anywhere in this class — unlike
 * AdvertisementService, which serves both a public owner and staff, every
 * method here is staff-only (see App\Policies\CommercialAdvertisementPolicy).
 *
 * Validation is performed explicitly inside this Service (mirrors
 * ReportService::submit()'s inline Validator::make() idiom) rather than
 * assumed to have already happened upstream, since no Livewire form exists
 * yet (Phase 18C) to have validated it first. update() deliberately
 * requires the full field set on every call, exactly like create() — this
 * is a full-replacement update, not a partial-patch one, since the only
 * caller this Phase anticipates (a future edit form, Phase 18C) will
 * always submit the whole form. No Telegram, notification, or Job is
 * dispatched anywhere in this class — Commercial Advertisements are
 * outside the Telegram publication scope entirely (Phase 18 plan §8).
 */
class CommercialAdvertisementService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    /**
     * @throws AuthorizationException when the actor is inactive or is not
     *         staff with sufficient permission
     * @throws CommercialAdvertisementException with reason 'invalid_data'
     *         when $data fails field validation
     */
    public function create(User $actor, array $data): CommercialAdvertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('create', CommercialAdvertisement::class);

        $validated = $this->validated($data);

        return DB::transaction(function () use ($actor, $validated) {
            $commercialAdvertisement = new CommercialAdvertisement($validated);

            $commercialAdvertisement->forceFill([
                'created_by' => $actor->id,
                'status' => CommercialAdvertisementStatus::Active,
                'rotation_weight' => $validated['rotation_weight'] ?? 1,
            ]);

            $commercialAdvertisement->save();

            $this->auditLog->log(
                $actor,
                'commercial_advertisement.created',
                CommercialAdvertisement::class,
                $commercialAdvertisement->id,
                null,
                [
                    'type' => $commercialAdvertisement->type->value,
                    'placement' => $commercialAdvertisement->placement->value,
                    'status' => $commercialAdvertisement->status->value,
                ],
            );

            return $commercialAdvertisement;
        });
    }

    /**
     * Full-replacement update — see this class's own docblock for why this
     * is deliberately not a partial patch. Does not alter `status`; use
     * pause()/resume() for lifecycle transitions.
     *
     * @throws AuthorizationException when the actor is inactive or is not
     *         staff with sufficient permission
     * @throws CommercialAdvertisementException with reason 'invalid_data'
     *         when $data fails field validation, or 'not_found' when the
     *         row no longer exists by the time the lock was acquired
     */
    public function update(User $actor, CommercialAdvertisement $commercialAdvertisement, array $data): CommercialAdvertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('update', $commercialAdvertisement);

        $validated = $this->validated($data);

        return DB::transaction(function () use ($actor, $commercialAdvertisement, $validated) {
            $locked = CommercialAdvertisement::query()->whereKey($commercialAdvertisement->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new CommercialAdvertisementException('not_found');
            }

            $trackedKeys = array_keys($validated);
            $before = $locked->only($trackedKeys);

            $locked->fill($validated);
            $locked->save();

            $after = $locked->only($trackedKeys);

            $this->auditLog->log($actor, 'commercial_advertisement.updated', CommercialAdvertisement::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * @throws AuthorizationException when the actor is inactive or is not
     *         staff with sufficient permission
     * @throws CommercialAdvertisementException with reason 'not_active' when
     *         the row is not currently `active`
     */
    public function pause(User $actor, CommercialAdvertisement $commercialAdvertisement): CommercialAdvertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('pause', $commercialAdvertisement);

        return DB::transaction(function () use ($actor, $commercialAdvertisement) {
            $locked = CommercialAdvertisement::query()->whereKey($commercialAdvertisement->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isActive()) {
                throw new CommercialAdvertisementException('not_active');
            }

            $before = $locked->only(['status']);

            $locked->forceFill(['status' => CommercialAdvertisementStatus::Paused])->save();

            $after = $locked->only(['status']);

            $this->auditLog->log($actor, 'commercial_advertisement.paused', CommercialAdvertisement::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * Jump pair of pause(). Deliberately does not resurrect an `expired`
     * row — only a currently-`paused` row may resume, matching the Phase
     * 18 plan's explicit decision (mirrors
     * AdvertisementService::restore()'s equivalent "only from suspended"
     * guard, adapted to this domain's own three-state lifecycle).
     *
     * @throws AuthorizationException when the actor is inactive or is not
     *         staff with sufficient permission
     * @throws CommercialAdvertisementException with reason 'not_paused' when
     *         the row is not currently `paused`
     */
    public function resume(User $actor, CommercialAdvertisement $commercialAdvertisement): CommercialAdvertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('resume', $commercialAdvertisement);

        return DB::transaction(function () use ($actor, $commercialAdvertisement) {
            $locked = CommercialAdvertisement::query()->whereKey($commercialAdvertisement->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isPaused()) {
                throw new CommercialAdvertisementException('not_paused');
            }

            $before = $locked->only(['status']);

            $locked->forceFill(['status' => CommercialAdvertisementStatus::Active])->save();

            $after = $locked->only(['status']);

            $this->auditLog->log($actor, 'commercial_advertisement.resumed', CommercialAdvertisement::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * Phase 18B — the only path an unattended scheduled sweep (Phase 18F's
     * not-yet-built ExpireCommercialAdvertisementsCommand) will ever be
     * allowed to transition an `active` Commercial Advertisement to
     * `expired` through. Mirrors
     * AdvertisementService::expireDueForSystemSweep()'s exact shape: no
     * $actor parameter, no Gate::authorize() call (a system sweep is not a
     * human making a choice), lock-then-recheck against a freshly re-read
     * row rather than the caller-supplied instance, and a safe `null`
     * return (never a thrown exception) when the row is no longer eligible
     * by the time the lock is acquired — an expected "already handled,
     * nothing to do" outcome for a sweep, not an error.
     *
     * Not called from anywhere yet — no command exists to invoke it until
     * Phase 18F. Exists now, in isolation, so it can be reviewed and tested
     * before any real row is affected by it, mirroring
     * AdvertisementService::calculateExpiresAt()'s identical
     * "built-before-wired" precedent (Phase 12B-1 before 12B-2).
     */
    public function expireDueForSystemSweep(CommercialAdvertisement $commercialAdvertisement): ?CommercialAdvertisement
    {
        return DB::transaction(function () use ($commercialAdvertisement) {
            $locked = CommercialAdvertisement::query()->whereKey($commercialAdvertisement->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isActive() || ! $locked->ends_at->isPast()) {
                return null;
            }

            $before = $locked->only(['status']);

            $locked->forceFill(['status' => CommercialAdvertisementStatus::Expired])->save();

            $after = $locked->only(['status']);

            $this->auditLog->log(null, 'commercial_advertisement.auto_expired', CommercialAdvertisement::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * Shared validation for create()/update(). Deliberately throws this
     * domain's own CommercialAdvertisementException (reason 'invalid_data')
     * rather than letting Illuminate\Validation\ValidationException escape
     * — mirrors ReportService::submit()'s identical choice to keep
     * framework validation exceptions out of the Service's public contract.
     * `type`/`placement` are validated via Illuminate\Validation\Rules\Enum
     * against the raw string so the subsequent mass-assignment into the
     * model's own enum-cast attributes can never itself throw a raw
     * \ValueError — by the time fill()/forceFill() runs, both values are
     * already confirmed valid.
     */
    private function validated(array $data): array
    {
        $validator = Validator::make($data, [
            'type' => ['required', new Enum(CommercialAdvertisementType::class)],
            'placement' => ['required', new Enum(CommercialAdvertisementPlacement::class)],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'image_path' => ['nullable', 'string'],
            'link_url' => ['required', 'url', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'rotation_weight' => ['nullable', 'integer', 'min:1'],
        ]);

        if ($validator->fails()) {
            throw new CommercialAdvertisementException('invalid_data');
        }

        return $validator->validated();
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot manage commercial advertisements.');
        }
    }
}
