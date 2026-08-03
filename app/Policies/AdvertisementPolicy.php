<?php

namespace App\Policies;

use App\Models\Advertisement;
use App\Models\User;

/**
 * Phase 2 Slice 2 — تصمیم محصول:
 * «Owners may edit only their own advertisements unless an administrator
 * has permission» + «Authorized administrators can approve, reject,
 * suspend, restore, and archive advertisements».
 *
 * الگوی مجوزدهی برای اقدامات مدیریتی دقیقاً از App\Policies\UserPolicy
 * پیروی می‌کند (رجوع به UserPolicy::suspend()/reactivate()): owner/
 * super_admin/admin به‌صورت پیش‌فرض دسترسی دارند (نقش کافی است، بدون
 * نیاز به Permission اختصاصی)، Moderator فقط با Permission صریح
 * «manage-advertisements» (طبق database/seeders/RoleSeeder.php، از قبل
 * موجود از Phase 1 و تا این Slice بدون استفاده — هیچ Permission جدیدی
 * اضافه نشده).
 */
class AdvertisementPolicy
{
    public function viewAny(?User $actor): bool
    {
        return true;
    }

    public function view(?User $actor, Advertisement $advertisement): bool
    {
        if ($advertisement->isPublished()) {
            return true;
        }

        if (! $actor) {
            return false;
        }

        return $actor->id === $advertisement->user_id || $this->canModerate($actor);
    }

    /**
     * ثبت آگهی: طبق User::canManageListings() (حساب Active + ایمیل
     * تأییدشده) — دقیقاً همان قیدی که Phase 1 برای ثبت/ویرایش آگهی از
     * قبل مستند کرده (PROF-002، رجوع به docblock همان متد).
     */
    public function create(User $actor): bool
    {
        return $actor->canManageListings();
    }

    /**
     * Owner فقط روی آگهی خودش، و فقط اگر خودش هنوز Active باشد (Suspended/
     * Banned نتواند ویرایش کند). غیر از Owner، فقط Staff مجاز طبق
     * canModerate() — دقیقاً «unless an administrator has permission».
     */
    public function update(User $actor, Advertisement $advertisement): bool
    {
        if ($actor->id === $advertisement->user_id) {
            return $actor->canManageListings();
        }

        return $this->canModerate($actor);
    }

    public function approve(User $actor, Advertisement $advertisement): bool
    {
        return $this->canModerate($actor);
    }

    public function reject(User $actor, Advertisement $advertisement): bool
    {
        return $this->canModerate($actor);
    }

    public function suspend(User $actor, Advertisement $advertisement): bool
    {
        return $this->canModerate($actor);
    }

    public function restore(User $actor, Advertisement $advertisement): bool
    {
        return $this->canModerate($actor);
    }

    public function archive(User $actor, Advertisement $advertisement): bool
    {
        return $this->canModerate($actor);
    }

    /**
     * Phase 17D — staff-only manual Telegram retraction/retry. Deliberately
     * cleanup-only, unlike every other staff ability above: this is the
     * first Telegram action ever allowed independent of an automatic
     * status transition (see App\Services\AdvertisementService::
     * retractTelegramPublicationsManually()), so the explicit product
     * decision was to make it strictly narrower than the existing
     * automatic paths, never broader — staff can never use it to pull a
     * still-published advertisement's Telegram presence while the
     * Website itself still shows it as live. The isPublished() guard is
     * enforced here (authorization layer), not only hidden in the admin
     * view, so Gate::authorize() itself throws for a published
     * advertisement regardless of how this ability is ever invoked.
     * "Has at least one still-`sent` publication to act on" is
     * deliberately NOT checked here — that is a matter of whether there is
     * anything *to do*, not whether the actor is *allowed*, and is instead
     * the Service's own precondition (see that method's docblock for why).
     */
    public function retractTelegramPublication(User $actor, Advertisement $advertisement): bool
    {
        if ($advertisement->isPublished()) {
            return false;
        }

        return $this->canModerate($actor);
    }

    /**
     * Phase 16D — narrow, owner-only withdrawal ability. Deliberately NOT
     * canModerate() (unlike archive() above, whose staff-only semantics
     * this Phase leaves entirely unchanged) — mirrors update()'s exact
     * ownership + canManageListings() bar: only the advertisement's own
     * owner, and only while their own account is Active + email-verified,
     * the same standing already required to create/edit a listing at all.
     * Staff do not gain access through this ability even if they also
     * canModerate() — a staff member acting on someone else's
     * advertisement must still go through archive(), never this method.
     */
    public function cancel(User $actor, Advertisement $advertisement): bool
    {
        return $actor->id === $advertisement->user_id && $actor->canManageListings();
    }

    /**
     * Phase 2 Slice 3 — Ability جدید مصرف‌شده توسط AdvertisementQueryService:
     * آیا actor مجاز است در یک Query داخلی/مدیریتی به آگهی‌هایی با هر
     * Status ای (نه فقط published) و متعلق به هر Owner ای دسترسی داشته
     * باشد؟ دقیقاً همان قید canModerate() («Authorized administrators can
     * approve, reject, suspend, restore, and archive advertisements») —
     * کسی که مجاز به تغییر وضعیت آگهی است، مجاز به دیدن همه وضعیت‌ها هم
     * هست. یک actor غیر Staff هنوز از طریق AdvertisementQueryService::query()
     * به آگهی‌های خودش (با هر Status) دسترسی دارد، اما نه آگهی دیگران.
     */
    public function viewAnyStatus(User $actor): bool
    {
        return $this->canModerate($actor);
    }

    /**
     * طبق RoleSeeder/ROLE_PERMISSION_MATRIX.md: owner/super_admin/admin
     * به‌طور پیش‌فرض دسترسی مدیریت آگهی دارند؛ Moderator فقط با Permission
     * صریح «manage-advertisements». actor باید Active هم باشد (نه
     * Suspended/Banned) — هیچ Route/Middleware ای در این Slice وجود ندارد
     * که این را برای Advertisement تضمین کند، پس این قید مستقیماً اینجا
     * (و به‌صورت مستقل در AdvertisementService — رجوع به docblock آن
     * کلاس برای دلیل این تکرار عمدی) اجرا می‌شود.
     */
    protected function canModerate(User $actor): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return $actor->hasAnyRole(['owner', 'super_admin', 'admin'])
            || ($actor->hasRole('moderator') && $actor->can('manage-advertisements'));
    }
}
