<?php

namespace App\Policies;

use App\Models\CommercialAdvertisement;
use App\Models\User;

/**
 * Phase 18B — staff-only, mirrors App\Policies\AdvertisementPolicy::
 * canModerate()'s exact shape. Unlike AdvertisementPolicy, there is no
 * owner/public-actor branch anywhere in this Policy: a Commercial
 * Advertisement (sponsor placement) is staff-authored directly and has no
 * self-service creation path at all (see the Phase 18 plan §2/§3) — every
 * ability here, without exception, is gated behind the same canModerate()
 * check.
 */
class CommercialAdvertisementPolicy
{
    public function viewAny(User $actor): bool
    {
        return $this->canModerate($actor);
    }

    public function view(User $actor, CommercialAdvertisement $commercialAdvertisement): bool
    {
        return $this->canModerate($actor);
    }

    public function create(User $actor): bool
    {
        return $this->canModerate($actor);
    }

    public function update(User $actor, CommercialAdvertisement $commercialAdvertisement): bool
    {
        return $this->canModerate($actor);
    }

    public function pause(User $actor, CommercialAdvertisement $commercialAdvertisement): bool
    {
        return $this->canModerate($actor);
    }

    public function resume(User $actor, CommercialAdvertisement $commercialAdvertisement): bool
    {
        return $this->canModerate($actor);
    }

    /**
     * طبق RoleSeeder/ROLE_PERMISSION_MATRIX.md کنوانسیون موجود: owner/
     * super_admin/admin به‌طور پیش‌فرض دسترسی مدیریت دارند؛ Moderator فقط
     * با Permission صریح «manage-commercial-ads» — دقیقاً هم‌ردیف
     * AdvertisementPolicy::canModerate()'s «manage-advertisements». actor
     * باید Active هم باشد (نه Suspended/Banned)، مستقل و تکراری‌بهنظر
     * (نه فقط از طریق Gate::before) — همان دلیل مستندشده در
     * AdvertisementPolicy::canModerate() و AdvertisementService's
     * guardActorIsActive(): AppServiceProvider's Gate::before bypasses هر
     * Ability ای که در $selfActionSensitiveAbilities نباشد، مستقل از نوع
     * Model هدف.
     */
    protected function canModerate(User $actor): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return $actor->hasAnyRole(['owner', 'super_admin', 'admin'])
            || ($actor->hasRole('moderator') && $actor->can('manage-commercial-ads'));
    }
}
