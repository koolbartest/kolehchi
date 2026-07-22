<?php

namespace App\Services;

use App\Models\TravelerVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 2 Slice 10A — query foundation for Registered Traveler, following
 * the same single-entry-point architecture as AdvertisementQueryService.
 *
 * Phase 2 Slice 10B-2 — applyFilters() gained origin/destination,
 * flight_date_from/to, and owner_search (name/email) filter keys for the
 * new admin review UI. Purely additive: the owner-vs-staff branching in
 * query() above is unchanged, and every new key is optional, so no existing
 * caller (Slice 10B-1 API) is affected by omitting them.
 *
 * Phase 2 Slice 10D — publicQuery() is the first public/guest entry point
 * for this domain (Slice 10A's docblock previously — and correctly, at the
 * time — said no such path existed; the public Registered Traveler
 * directory is the deliberate, approved product decision that changes
 * that). It intentionally does NOT reuse query()/applyFilters(): those are
 * only ever reachable with an authenticated $actor and accept filter keys
 * (status, user_id, owner_search, advertisement_id) that must never be
 * caller-controlled on a guest-facing endpoint. publicQuery() instead
 * hard-codes TravelerVerification::scopePubliclyActive() (approved AND not
 * due for expiration — see that scope's docblock) and only accepts a
 * separate, narrow allow-list of safe filters via applyPublicFilters().
 * TravelerVerificationPolicy is untouched and not consulted here, same as
 * AdvertisementQueryService::publicQuery() never consults
 * AdvertisementPolicy.
 */
class TravelerVerificationQueryService
{
    public function publicQuery(array $filters = []): Builder
    {
        $query = TravelerVerification::query()->publiclyActive();

        $this->applyPublicFilters($query, $filters);

        return $query->orderBy('flight_date')->orderByDesc('id');
    }

    public function query(User $actor, array $filters = []): Builder
    {
        if (Gate::forUser($actor)->allows('viewAnyStatus', TravelerVerification::class)) {
            $query = TravelerVerification::query();
            $this->applyFilters($query, $filters);

            return $query->orderByDesc('created_at')->orderByDesc('id');
        }

        $ownFilters = $filters;
        unset($ownFilters['user_id']);

        $query = TravelerVerification::query()->ownedBy($actor->id);
        $this->applyFilters($query, $ownFilters);

        return $query->orderByDesc('created_at')->orderByDesc('id');
    }

    private function applyFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['status'] ?? null, fn (Builder $q, string $v) => $q->ofStatus($v))
            ->when($filters['user_id'] ?? null, fn (Builder $q, int $v) => $q->ownedBy($v))
            ->when($filters['advertisement_id'] ?? null, fn (Builder $q, int $v) => $q->where('advertisement_id', $v))
            ->when($filters['due_for_expiration'] ?? false, fn (Builder $q) => $q->dueForExpiration())
            ->when($filters['origin_country'] ?? null, fn (Builder $q, string $v) => $q->where('origin_country', $v))
            ->when($filters['origin_city'] ?? null, fn (Builder $q, string $v) => $q->where('origin_city', 'like', "%{$v}%"))
            ->when($filters['destination_country'] ?? null, fn (Builder $q, string $v) => $q->where('destination_country', $v))
            ->when($filters['destination_city'] ?? null, fn (Builder $q, string $v) => $q->where('destination_city', 'like', "%{$v}%"))
            ->when($filters['flight_date_from'] ?? null, fn (Builder $q, string $v) => $q->whereDate('flight_date', '>=', $v))
            ->when($filters['flight_date_to'] ?? null, fn (Builder $q, string $v) => $q->whereDate('flight_date', '<=', $v))
            ->when($filters['owner_search'] ?? null, function (Builder $q, string $v) {
                $q->whereHas('user', function (Builder $u) use ($v) {
                    $u->where('name', 'like', "%{$v}%")->orWhere('email', 'like', "%{$v}%");
                });
            });
    }

    /**
     * Deliberately separate from applyFilters(): only origin/destination/
     * flight-date keys are accepted here — no status, user_id,
     * advertisement_id, due_for_expiration, or owner_search, so a guest
     * request can never narrow (or widen) past what
     * scopePubliclyActive() already guarantees.
     */
    private function applyPublicFilters(Builder $query, array $filters): void
    {
        $query
            ->when($filters['origin_country'] ?? null, fn (Builder $q, string $v) => $q->where('origin_country', $v))
            ->when($filters['origin_city'] ?? null, fn (Builder $q, string $v) => $q->where('origin_city', 'like', "%{$v}%"))
            ->when($filters['destination_country'] ?? null, fn (Builder $q, string $v) => $q->where('destination_country', $v))
            ->when($filters['destination_city'] ?? null, fn (Builder $q, string $v) => $q->where('destination_city', 'like', "%{$v}%"))
            ->when($filters['flight_date_from'] ?? null, fn (Builder $q, string $v) => $q->whereDate('flight_date', '>=', $v))
            ->when($filters['flight_date_to'] ?? null, fn (Builder $q, string $v) => $q->whereDate('flight_date', '<=', $v));
    }
}
