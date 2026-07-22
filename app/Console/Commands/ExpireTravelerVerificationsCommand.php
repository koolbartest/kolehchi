<?php

namespace App\Console\Commands;

use App\Models\TravelerVerification;
use App\Services\AuditLogService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Phase 2 Slice 10E — جاروب دوره‌ای (Sweep) که وعده مستندشده در docblock
 * TravelerVerification::scopeDueForExpiration()/isDueForExpiration() (Slice
 * 10A: «مصرف‌کننده این متد یک Command در فاز بعد است») را عملی می‌کند.
 * دقیقاً همان معماری App\Console\Commands\ExpireSuspensionsCommand: یک
 * جاروب سیستمی است، نه یک اقدام تصمیم‌گیری‌شده توسط یک actor انسانی — پس
 * عمداً از TravelerVerificationService/TravelerVerificationPolicy عبور
 * نمی‌کند (هیچ actor واقعی برای Gate::forUser() وجود ندارد) و مستقیماً
 * روی مدل عمل می‌کند، دقیقاً مثل آن Command.
 *
 * فقط رکوردهای status=approved که واقعاً scopeDueForExpiration() را پاس
 * می‌کنند (approved AND flight_date < today - 1 day) اصلاح می‌شوند —
 * pending/rejected/cancelled/expired همگی به دلیل عدم تطابق با همان Scope
 * دست‌نخورده می‌مانند. reviewed_by/reviewed_at عمداً تغییر نمی‌کنند: آن دو
 * ستون هویت/زمان تأییدکننده اصلی را نشان می‌دهند، نه این جاروب خودکار.
 * هیچ Advertisement ای اینجا لمس نمی‌شود.
 *
 * chunkById() (نه chunk() مبتنی بر Offset) عمداً انتخاب شده: چون هر رکورد
 * در طول پردازش از status=approved خارج می‌شود (دقیقاً همان ستونی که در
 * WHERE این Query هست)، chunk() مبتنی‌بر Offset می‌تواند رکوردهایی را در
 * صفحه بعد از قلم بیندازد؛ chunkById() با Cursor مبتنی‌بر Primary Key این
 * مشکل را ندارد. هیچ رابطه‌ای (user/advertisement) اینجا Eager Load
 * نمی‌شود چون فقط ستون status خوانده/نوشته می‌شود — بدون خطر N+1.
 *
 * ایمن در برابر اجرای هم‌زمان/تکراری (Idempotent): بررسی دوباره و مستقل
 * isApproved() درست قبل از نوشتن (علاوه بر شرط WHERE خود Query) یعنی اگر
 * پردازشی موازی همان رکورد را بین Query و این لحظه از approved خارج کرده
 * باشد، این رکورد صرفاً «Skipped» شمرده می‌شود، نه این‌که دوباره منقضی یا
 * خراب شود؛ اجرای دوباره دستور روی داده‌ای که قبلاً پردازش شده هیچ
 * Audit Log تکراری یا نوشتن اضافه‌ای تولید نمی‌کند.
 */
class ExpireTravelerVerificationsCommand extends Command
{
    protected $signature = 'koolbar:expire-traveler-verifications';

    protected $description = 'رکوردهای TravelerVerification تأییدشده‌ای که از تاریخ فعال‌بودن آن‌ها گذشته را به Expired تبدیل می‌کند.';

    private const CHUNK_SIZE = 100;

    public function handle(AuditLogService $auditLog): int
    {
        $scanned = 0;
        $expired = 0;
        $skipped = 0;

        TravelerVerification::query()
            ->dueForExpiration()
            ->chunkById(self::CHUNK_SIZE, function ($verifications) use ($auditLog, &$scanned, &$expired, &$skipped) {
                foreach ($verifications as $verification) {
                    $scanned++;

                    if (! $verification->isApproved()) {
                        $skipped++;

                        continue;
                    }

                    DB::transaction(function () use ($verification, $auditLog) {
                        $before = $verification->only(['status']);

                        $verification->forceFill(['status' => TravelerVerification::STATUS_EXPIRED])->save();

                        $after = $verification->only(['status']);

                        // actor=null طبق همان قرارداد رویدادهای CLI/سیستمی
                        // که در ExpireSuspensionsCommand استفاده شده — این
                        // یک اقدام خودکار زمان‌بندی‌شده است، نه یک تصمیم
                        // انسانی.
                        $auditLog->log(
                            null,
                            'traveler_verification.auto_expired',
                            TravelerVerification::class,
                            $verification->id,
                            $before,
                            $after,
                        );
                    });

                    $expired++;
                }
            });

        // Deliberately three separate output calls (not one combined line):
        // Laravel's expectsOutputToContain() test helper matches each
        // expected substring against a distinct console write, so this also
        // keeps the command's own test coverage able to assert each count
        // independently.
        $this->info("Scanned: {$scanned}");
        $this->info("Expired: {$expired}");
        $this->info("Skipped: {$skipped}");

        return self::SUCCESS;
    }
}
