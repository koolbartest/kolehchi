<?php

namespace App\Support;

/**
 * ترتیب سلسله‌مراتب نقش‌ها طبق ROLE_PERMISSION_MATRIX.md.
 * عدد کمتر = دسترسی بالاتر. برای جلوگیری از Role Escalation استفاده می‌شود:
 * «هیچ Staff نتواند مجوز بالاتر از خودش اعطا کند» و «هیچ Staff نتواند روی
 * هم‌رتبه یا بالاتر از خودش عملیات مدیریتی انجام دهد» (رفع اشکال گزارش‌شده
 * در بازبینی مستقل Revision 1).
 */
final class RoleHierarchy
{
    public const ORDER = [
        'owner' => 0,
        'super_admin' => 1,
        'admin' => 2,
        'verification_admin' => 3,
        'moderator' => 3,
        'user' => 4,
    ];

    /**
     * نقش‌هایی که از مسیر عمومی assignRole قابل اعطا هستند. «owner» عمداً
     * در این فهرست نیست: ایجاد/انتقال Owner فقط از طریق دستور امن
     * `koolbar:seed-owner` مجاز است، نه از پنل مدیریت (طبق تصمیم صریح
     * Revision 2: فقط یک Owner مجاز، انتقال مالکیت خارج از Scope).
     */
    public const ASSIGNABLE_ROLES = ['super_admin', 'admin', 'verification_admin', 'moderator', 'user'];

    public static function rank(string $role): int
    {
        return self::ORDER[$role] ?? PHP_INT_MAX;
    }

    /**
     * true اگر actor مجاز به اعطای نقش $targetRole باشد.
     * «owner» هرگز از این مسیر قابل اعطا نیست، حتی توسط خود Owner.
     */
    public static function canGrant(array $actorRoles, string $targetRole): bool
    {
        if ($targetRole === 'owner') {
            return false;
        }

        if (! in_array($targetRole, self::ASSIGNABLE_ROLES, true)) {
            return false;
        }

        if (empty($actorRoles)) {
            return false;
        }

        if (in_array('owner', $actorRoles, true)) {
            return true;
        }

        $actorBestRank = min(array_map([self::class, 'rank'], $actorRoles));
        $targetRank = self::rank($targetRole);

        // یک Staff نمی‌تواند نقشی با رتبه مساوی یا بالاتر از خودش اعطا کند.
        return $targetRank > $actorBestRank;
    }

    /**
     * true اگر actor مجاز باشد روی کاربری با نقش‌های فعلی $targetRoles
     * عملیات مدیریتی (Suspend/Ban/Role Change/...) انجام دهد.
     *
     * قواعد:
     * - Owner می‌تواند روی هرکسی (از جمله خودش) عمل کند.
     * - هیچ‌کس جز Owner نمی‌تواند روی Owner عمل کند.
     * - یک Staff فقط می‌تواند روی کسی عمل کند که رتبه او (بدترین/بالاترین
     *   نقش) عدد رتبه بزرگ‌تری (دسترسی پایین‌تری) از actor داشته باشد؛
     *   یعنی هم‌رتبه یا بالاتر مجاز نیست.
     */
    public static function actorCanActOn(array $actorRoles, array $targetRoles): bool
    {
        if (empty($actorRoles)) {
            return false;
        }

        if (in_array('owner', $actorRoles, true)) {
            return true;
        }

        if (in_array('owner', $targetRoles, true)) {
            return false;
        }

        $actorBestRank = min(array_map([self::class, 'rank'], $actorRoles));
        $targetBestRank = empty($targetRoles)
            ? self::rank('user')
            : min(array_map([self::class, 'rank'], $targetRoles));

        return $actorBestRank < $targetBestRank;
    }

    public static function isStaffRole(string $role): bool
    {
        return in_array($role, ['owner', 'super_admin', 'admin', 'verification_admin', 'moderator'], true);
    }
}
