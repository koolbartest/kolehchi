<?php

namespace App\Services;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementStatus;
use App\Models\CommercialAdvertisement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 18B — read side for the Commercial Advertisement (sponsor
 * placement) domain. Two deliberately distinct entry points, mirroring
 * AdvertisementQueryService's own public/internal split:
 *
 * - adminQuery(): staff-only (authorized via
 *   CommercialAdvertisementPolicy::viewAny()), all statuses, no filtering
 *   of "eligible to display" — an admin list needs to see paused/expired
 *   rows too.
 * - eligibleForPlacement(): the single method any future rendering surface
 *   (Phase 18E's PlacementSlot component) will ever call. This is the one
 *   place "eligible to display" is decided for this entire domain — see
 *   App\Models\CommercialAdvertisement's own docblock for why that logic
 *   was deliberately kept out of the model in Phase 18A and deferred here.
 *   No query scope on the model backs this filter; the three conditions
 *   (placement match, `active` status, current instant inside
 *   [starts_at, ends_at]) are applied directly in this method so there is
 *   exactly one implementation of "eligible," not a model scope plus a
 *   second, potentially-diverging definition here.
 */
class CommercialAdvertisementQueryService
{
    public function adminQuery(User $actor): Builder
    {
        Gate::forUser($actor)->authorize('viewAny', CommercialAdvertisement::class);

        return CommercialAdvertisement::query()->orderByDesc('created_at')->orderByDesc('id');
    }

    /**
     * Weighted-random selection among every Commercial Advertisement
     * currently eligible for $placement, using each candidate's
     * `rotation_weight` as its selection weight (cumulative-weight +
     * random_int(1, totalWeight)). Deliberately stateless — no "last
     * shown" record is read or written anywhere, matching every other
     * query service in this project (see the Phase 18 plan §5/§10 for why
     * this specific algorithm was chosen and flagged as a proposal, not a
     * specified requirement).
     *
     * $randomIntFn is injectable so this method is deterministic and
     * directly testable without depending on real randomness — a real
     * caller never passes it, defaulting to PHP's own random_int().
     *
     * Returns null when nothing is currently eligible for $placement —
     * an expected, ordinary outcome (no sponsor currently booked for this
     * slot), never an error.
     *
     * @param  (callable(int, int): int)|null  $randomIntFn
     */
    public function eligibleForPlacement(CommercialAdvertisementPlacement $placement, ?callable $randomIntFn = null): ?CommercialAdvertisement
    {
        $randomIntFn ??= random_int(...);

        $candidates = CommercialAdvertisement::query()
            ->where('placement', $placement->value)
            ->where('status', CommercialAdvertisementStatus::Active->value)
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>=', now())
            ->get();

        if ($candidates->isEmpty()) {
            return null;
        }

        $totalWeight = (int) $candidates->sum('rotation_weight');

        if ($totalWeight <= 0) {
            return $candidates->first();
        }

        $roll = $randomIntFn(1, $totalWeight);

        $cumulative = 0;

        foreach ($candidates as $candidate) {
            $cumulative += $candidate->rotation_weight;

            if ($roll <= $cumulative) {
                return $candidate;
            }
        }

        // Unreachable in practice ($roll is bounded by $totalWeight above),
        // kept only so this method has a well-typed fallback rather than an
        // implicit null if a future edit to the loop above ever breaks that
        // invariant.
        return $candidates->last();
    }
}
