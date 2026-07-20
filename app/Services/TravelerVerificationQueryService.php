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
            ->when($filters['due_for_expiration'] ?? false, fn (Builder $q) => $q->dueForExpiration());
    }
}
