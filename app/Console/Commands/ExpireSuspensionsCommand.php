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
 *
 * Phase 20 hardening (مورد 11.3) — قبلاً این دستور همه ردیف‌های مطابق را
 * یک‌جا با get() (Unlocked) می‌خواند و بدون هیچ Lock/Re-check ای مستقیم
 * می‌نوشت. اگر بین این خواندن و نوشتن، همان کاربر توسط یک اقدام دیگر
 * (مثلاً UserManagement::ban() از پنل ادمین) به Banned ارتقا می‌یافت، این
 * دستور بی‌سروصدا آن Ban را به Active برمی‌گرداند — بدتر از محدودیت
 * مستندشده و پذیرفته‌شده «یک ردیف Audit Log تکراری بی‌ضرر». اکنون هر ردیف
 * با chunkById() پیمایش و جداگانه، داخل Transaction خودش، با
 * lockForUpdate() تازه خوانده و پیش‌شرط (هنوز Suspended و واقعاً منقضی)
 * دوباره روی همان نسخه Locked بررسی می‌شود — دقیقاً همان الگوی
 * App\Services\ContactRequestService::expireDueForSystemSweep() و
 * transitionAsModerator()/transitionAsStaff() (رجوع به AdvertisementService/
 * TravelerVerificationService). chunkById() (نه chunk() مبتنی بر Offset)
 * چون هر ردیف در همان لحظه که اصلاح می‌شود از مجموعه منطبق WHERE خارج
 * می‌شود — دقیقاً همان دلیلی که سایر دستورات Sweep این پروژه (مثل
 * ExpireContactRequestsCommand) از قبل مستند کرده‌اند.
 */
class ExpireSuspensionsCommand extends Command
{
    protected $signature = 'koolbar:expire-suspensions';

    protected $description = 'کاربران Suspended که suspended_until آن‌ها گذشته را به Active اصلاح می‌کند (جاروب دوره‌ای مکمل isActive()).';

    private const CHUNK_SIZE = 100;

    public function handle(AuditLogService $auditLog): int
    {
        $scanned = 0;
        $expired = 0;

        User::query()
            ->where('status', User::STATUS_SUSPENDED)
            ->whereNotNull('suspended_until')
            ->where('suspended_until', '<=', now())
            ->chunkById(self::CHUNK_SIZE, function ($batch) use ($auditLog, &$scanned, &$expired) {
                foreach ($batch as $user) {
                    $scanned++;

                    $result = DB::transaction(function () use ($user, $auditLog) {
                        $locked = User::query()->whereKey($user->id)->lockForUpdate()->first();

                        if (! $locked
                            || $locked->status !== User::STATUS_SUSPENDED
                            || $locked->suspended_until === null
                            || $locked->suspended_until->isFuture()) {
                            return null;
                        }

                        $locked->forceFill([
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
                            $locked->id,
                            ['status' => User::STATUS_SUSPENDED],
                            ['status' => User::STATUS_ACTIVE],
                        );

                        return $locked;
                    });

                    if ($result !== null) {
                        $expired++;
                    }
                }
            });

        if ($scanned === 0) {
            $this->info('هیچ Suspend منقضی‌شده‌ای برای اصلاح یافت نشد.');

            return self::SUCCESS;
        }

        $this->info("تعداد {$expired} کاربر از {$scanned} بررسی‌شده با Suspend منقضی‌شده به Active اصلاح شدند.");

        return self::SUCCESS;
    }
}
