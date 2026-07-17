<?php

namespace App\Policies;

use App\Models\User;
use App\Support\RoleHierarchy;

class UserPolicy
{
    /**
     * دسترسی به بخش «مدیریت کاربران» در پنل ادمین.
     *
     * رفع اشکال Revision 3 مورد ۶: طبق ROLE_PERMISSION_MATRIX.md ستون
     * «مدیریت کاربران» برای Verification Admin فقط «مشاهده محدود» است، نه
     * دسترسی کامل به همان صفحه User Management که Admin/Moderator می‌بینند.
     * چون در Phase 1 هیچ ماژول Verification واقعی ساخته نشده (Phase 3)،
     * Verification Admin عملاً چیزی برای «مشاهده محدود» ندارد؛ اعطای
     * دسترسی کامل به این صفحه به این نقش در Phase 1 با ماتریس مغایرت دارد
     * و حذف شده است. این نقش با ورود به Phase 3 دسترسی مرتبط با همان فاز
     * را دریافت می‌کند، نه این صفحه.
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyRole(['owner', 'super_admin', 'admin', 'moderator']);
    }

    public function view(User $actor, User $target): bool
    {
        return $actor->id === $target->id || $this->viewAny($actor);
    }

    public function update(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return true;
        }

        return RoleHierarchy::actorCanActOn(
            $actor->getRoleNames()->toArray(),
            $target->getRoleNames()->toArray()
        ) && $actor->hasAnyRole(['owner', 'super_admin', 'admin']);
    }

    /**
     * تغییر Role کاربر. سه شرط هم‌زمان لازم است:
     * ۱) actor نقش مدیریتی کافی داشته باشد،
     * ۲) actor بتواند روی رتبه فعلی target عمل کند (actorCanActOn)،
     * ۳) actor مجاز به اعطای دقیقاً همان $newRole باشد (canGrant، که «owner»
     *    و نقش‌های نامعتبر را همیشه رد می‌کند).
     */
    /**
     * تغییر Role کاربر. سه شرط هم‌زمان لازم است، به‌علاوه یک قید مطلق:
     * هیچ actor — حتی Owner — هرگز نمی‌تواند نقش خودش را از این مسیر تغییر
     * دهد (رفع اشکال Revision 3 مورد ۳: «Self-role-change» ممنوع است تا
     * از قفل‌شدن ناخواسته یا سوءاستفاده جلوگیری شود؛ تغییر Owner فقط از
     * طریق دستور امن `koolbar:seed-owner` مجاز است).
     */
    public function assignRole(User $actor, User $target, string $newRole): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        if (! $actor->hasAnyRole(['owner', 'super_admin', 'admin'])) {
            return false;
        }

        $actorRoles = $actor->getRoleNames()->toArray();
        $targetRoles = $target->getRoleNames()->toArray();

        if (! RoleHierarchy::actorCanActOn($actorRoles, $targetRoles)) {
            return false;
        }

        return RoleHierarchy::canGrant($actorRoles, $newRole);
    }

    /**
     * هیچ کاربری — از جمله Owner — نمی‌تواند خودش را Suspend کند
     * (رفع اشکال Revision 3 مورد ۳: Self-suspend ممنوع).
     *
     * رفع اشکالات Revision 4 مورد ۵ و ۶:
     * ۱) «Suspend روی کاربر banned ممنوع باشد» — Ban یک وضعیت دائمی و
     *    شدیدتر است؛ Suspend (تعلیق موقت) روی کاربری که از قبل Banned
     *    است بی‌معناست و اکنون صریحاً رد می‌شود. (خنثی‌کردن Ban فقط از
     *    مسیر reactivate() و فقط با اختیار هم‌تراز Ban ممکن است — به
     *    reactivate() در پایین رجوع شود.)
     * ۲) «Permission واقعی Moderator» — طبق ROLE_PERMISSION_MATRIX.md
     *    Moderator فقط «طبق Permission» می‌تواند Suspend موقت اعمال کند؛
     *    خود نقش Moderator به‌تنهایی دیگر کافی نیست (قبلاً هر Moderator
     *    بدون هیچ Permission اختصاصی می‌توانست Suspend کند — رفع شد).
     *    Admin (طبق ماتریس، ستون «مدیریت کاربران» = ✓ کامل، بدون قید
     *    «با مجوز») نیازی به Permission اختصاصی ندارد.
     */
    public function suspend(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        if ($target->isBanned()) {
            return false;
        }

        $allowed = $actor->hasAnyRole(['owner', 'super_admin', 'admin'])
            || ($actor->hasRole('moderator') && $actor->can('suspend-users'));

        if (! $allowed) {
            return false;
        }

        return RoleHierarchy::actorCanActOn(
            $actor->getRoleNames()->toArray(),
            $target->getRoleNames()->toArray()
        );
    }

    /**
     * هیچ کاربری نمی‌تواند خودش را Reactivate کند از این مسیر (اساساً
     * بی‌معناست چون کاربر Suspended/Banned امکان استفاده از پنل را ندارد؛
     * اما به‌صورت صریح هم مسدود می‌شود تا هیچ مسیر جانبی باز نماند).
     *
     * رفع اشکال Revision 4 مورد ۵: این متد اکنون به وضعیت فعلی $target
     * حساس است (Status-aware)، نه صرفاً به نقش actor:
     *
     * ۱) «Reactivate فقط برای کاربر suspended مجاز باشد» — اگر target از
     *    قبل Active باشد، Reactivate بی‌معناست و رد می‌شود.
     * ۲) اگر target Suspended باشد، این یک عملیات هم‌تراز خود Suspend است:
     *    هر actor ای که می‌توانست او را Suspend کند (owner/super_admin/
     *    admin به‌صورت پیش‌فرض، Moderator فقط با Permission
     *    «suspend-users») می‌تواند او را هم Reactivate کند.
     * ۳) اگر target Banned باشد، این یعنی «خنثی‌کردن Ban» — طبق درخواست
     *    صریح بازبینی («Moderator نتواند کاربر banned را Reactivate کند»
     *    و «Admin بدون مجوز Ban نتواند Ban را خنثی کند»)، این حالت به
     *    همان اختیار لازم برای خود Ban نیاز دارد: owner/super_admin
     *    همیشه مجاز، admin فقط با Permission «ban-users»، Moderator هرگز
     *    (even اگر Permission «suspend-users» را داشته باشد — Suspend و
     *    خنثی‌کردن Ban دو اختیار متفاوت‌اند).
     */
    public function reactivate(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        if ($target->isActive()) {
            return false;
        }

        if ($target->isBanned()) {
            $allowed = $actor->hasAnyRole(['owner', 'super_admin'])
                || ($actor->hasRole('admin') && $actor->can('ban-users'));
        } else {
            // target->isSuspended()
            $allowed = $actor->hasAnyRole(['owner', 'super_admin', 'admin'])
                || ($actor->hasRole('moderator') && $actor->can('suspend-users'));
        }

        if (! $allowed) {
            return false;
        }

        return RoleHierarchy::actorCanActOn(
            $actor->getRoleNames()->toArray(),
            $target->getRoleNames()->toArray()
        );
    }

    /**
     * هیچ کاربری — از جمله Owner و Super Admin — نمی‌تواند خودش را Ban کند
     * (رفع اشکال Revision 3 مورد ۳: Self-ban ممنوع).
     */
    public function ban(User $actor, User $target): bool
    {
        if ($actor->id === $target->id) {
            return false;
        }

        $allowed = $actor->hasAnyRole(['owner', 'super_admin'])
            || ($actor->hasRole('admin') && $actor->can('ban-users'));

        if (! $allowed) {
            return false;
        }

        return RoleHierarchy::actorCanActOn(
            $actor->getRoleNames()->toArray(),
            $target->getRoleNames()->toArray()
        );
    }
}
