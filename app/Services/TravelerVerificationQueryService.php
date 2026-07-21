<?php

namespace App\Services;

use App\Models\TravelerVerification;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Gate;

/**
 * Phase 2 Slice 10A — query foundation for Registered Traveler, following
 * the same single-entry-point architecture as AdvertisementQueryService.
 * There is no public/guest entry point here (unlike
 * AdvertisementQueryService::publicQuery()): a traveler verification
 * record is never publicly visible, only to its owner or to staff — see
 * TravelerVerificationPolicy's docblock.
 *
 * Phase 2 Slice 10B-2 — applyFilters() gained origin/destination,
 * flight_date_from/to, and owner_search (name/email) filter keys for the
 * new admin review UI. Purely additive: the owner-vs-staff branching in
 * query() above is unchanged, and every new key is optional, so no existing
 * caller (Slice 10B-1 API) is affected by omitting them.
 */
class TravelerVerificationQueryService
{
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
}
