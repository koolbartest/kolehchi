<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * نقش‌های ثابت طبق ROLE_PERMISSION_MATRIX.md.
 * مجوزهای «با مجوز» ذکرشده در ماتریس (مثل ban-users برای Admin) به‌صورت
 * Permission جداگانه تعریف می‌شوند تا هر Instance بتواند جدا فعال/غیرفعال شود.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        $roles = ['owner', 'super_admin', 'admin', 'verification_admin', 'moderator', 'user'];

        foreach ($roles as $role) {
            Role::firstOrCreate(['name' => $role, 'guard_name' => 'web']);
        }

        $permissions = [
            'ban-users',
            'manage-settings',
            'manage-advertisements',
            'confirm-manual-payments',
            'approve-traveler-verifications',
            // Revision 4 مورد ۶: طبق ROLE_PERMISSION_MATRIX.md نقش Moderator
            // فقط «طبق Permission» می‌تواند Warning/Suspend موقت اعمال کند —
            // خود نقش Moderator به‌تنهایی کافی نیست. warn-users در Phase 1
            // به هیچ Gate واقعی متصل نیست چون ویژگی Warning هنوز ساخته
            // نشده (خارج از Scope Phase 1)؛ فقط از هم‌اکنون Permission آن
            // Seed می‌شود تا وقتی ویژگی Warning در فاز بعد اضافه شد، از
            // همین Permission (بدون Migration جدید) استفاده کند.
            'suspend-users',
            'warn-users',
            // Phase 14D — گیت مجوز حل اختلاف تعامل، به‌طور صریح مستقل از
            // نقش Admin (طبق الگوی approve-traveler-verifications، نه
            // manage-advertisements): حل اختلاف قضاوتی روی اعتبار/رفتار دو
            // کاربر است، نه یک تصمیم محتوایی روتین — رجوع به
            // App\Policies\InteractionPolicy::canModerate() برای اجرای واقعی.
            'resolve-interaction-disputes',
            // Phase 15B-A — گیت دید مدیریتی گزارش‌ها (Report)، طبق همان
            // الگوی resolve-interaction-disputes/approve-traveler-verifications:
            // مستقل از نقش Admin — رجوع به App\Policies\ReportPolicy::
            // canModerate() برای اجرای واقعی. هیچ متد Transition واقعی
            // (resolve/dismiss) هنوز روی این Permission متکی نیست — فقط
            // پایه دامنه (Phase 15B-A)؛ چرخه مدیریتی واقعی در Phase 15B-C.
            'moderate-reports',
            // Phase 15C — Review Staff Moderation. Same pattern as
            // moderate-reports/resolve-interaction-disputes/
            // approve-traveler-verifications: independent of the Admin
            // role — see App\Policies\ReviewPolicy::canModerate() for the
            // real enforcement. No transition method relied on this
            // permission before this Slice (Review Domain and Submission
            // only had submit(), gated by participant standing, not this
            // permission at all).
            'moderate-reviews',
            // Phase 18B — Commercial Advertisement (sponsor placement)
            // staff management. Same pattern as manage-advertisements:
            // independent of the Admin role — see
            // App\Policies\CommercialAdvertisementPolicy::canModerate() for
            // the real enforcement. Unlike manage-advertisements, every
            // ability in that Policy (not just moderation actions) is
            // gated behind this one permission for Moderator, since this
            // domain has no owner-facing path at all for a Moderator to
            // already have weaker default access to.
            'manage-commercial-ads',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
        }

        // Owner و Super Admin به‌صورت پیش‌فرض همه Permissionهای فوق را دارند
        // (از طریق hasAnyRole در Policyها بررسی می‌شود، نه صرفاً Permission
        // مستقیم)؛ اما برای Admin که «با مجوز» عمل می‌کند، Permission را
        // به‌صورت صریح در پنل Role Management (فاز بعد) قابل تخصیص می‌کنیم.
        // در Phase 1 هیچ Permission به‌صورت خودکار به Admin یا Moderator داده
        // نمی‌شود تا اصل کمترین دسترسی رعایت شود؛ Owner باید صریحاً از پنل
        // Role Management (فاز بعد) یا مستقیماً در دیتابیس تخصیص دهد. رجوع
        // به App\Policies\UserPolicy::suspend() برای اجرای واقعی این قاعده:
        // Moderator بدون Permission «suspend-users» اجازه Suspend موقت
        // ندارد، حتی اگر نقش او Moderator باشد.
    }
}
