<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * رفع اشکال Revision 4 مورد ۹ (بخش مکمل Job/Scheduler — تصمیم کامل و
 * تحلیل آن در App\Models\User::isActive() مستند شده است).
 *
 * این دستور یک جاروب دوره‌ای (Sweep) است، نه منبع حقیقت رفتاری: هدف آن
 * اصلاح رکوردهای دیتابیس کاربرانی است که مدت‌ها پیش Suspend آن‌ها منقضی
 * شده اما به هیچ دلیلی وارد سیستم نشده‌اند (پس isActive() آن‌ها هرگز
 * به‌صورت Lazy فراخوانی/اصلاح نشده) — مثلاً برای درستی فهرست/فیلتر
 * «Suspended» در پنل Admin حتی وقتی خود کاربر هفته‌ها لاگین نکرده است.
 *
 * ایمن در برابر اجرای هم‌زمان/تکراری: فقط رکوردهایی که هنوز status=suspended
 * و suspended_until گذشته دارند به‌روزرسانی می‌شوند؛ اجرای دوباره دستور
 * روی همان داده هیچ اثر اضافه‌ای ندارد (Idempotent).
 */
class ExpireSuspensionsCommand extends Command
{
    protected $signature = 'koolbar:expire-suspensions';

    protected $description = 'کاربران Suspended که suspended_until آن‌ها گذشته را به Active اصلاح می‌کند (جاروب دوره‌ای مکمل isActive()).';

    public function handle(AuditLogService $auditLog): int
    {
        $expiredUsers = User::query()
            ->where('status', User::STATUS_SUSPENDED)
            ->whereNotNull('suspended_until')
            ->where('suspended_until', '<=', now())
            ->get();

        if ($expiredUsers->isEmpty()) {
            $this->info('هیچ Suspend منقضی‌شده‌ای برای اصلاح یافت نشد.');

            return self::SUCCESS;
        }

        foreach ($expiredUsers as $user) {
            DB::transaction(function () use ($user, $auditLog) {
                $user->forceFill([
                    'status' => User::STATUS_ACTIVE,
                    'suspended_until' => null,
                ])->save();

                // actor=null طبق همان قرارداد رویدادهای CLI/سیستمی که در
                // SeedOwnerCommand استفاده شده — این یک اقدام خودکار
                // زمان‌بندی‌شده است، نه یک تصمیم انسانی.
                $auditLog->log(
                    null,
                    'user.suspension_auto_expired',
                    User::class,
                    $user->id,
                    ['status' => User::STATUS_SUSPENDED],
                    ['status' => User::STATUS_ACTIVE],
                );
            });
        }

        $this->info("تعداد {$expiredUsers->count()} کاربر با Suspend منقضی‌شده به Active اصلاح شدند.");

        return self::SUCCESS;
    }
}
