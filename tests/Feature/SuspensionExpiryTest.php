<?php

namespace Tests\Feature;

use App\Models\AdminAuditLog;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * پوشش Revision 4 مورد ۹: تصمیم قطعی مستندشده درباره انقضای Suspend موقت
 * — رجوع به تحلیل کامل در docblock App\Models\User::isActive() و
 * App\Console\Commands\ExpireSuspensionsCommand. این فایل هر دو مسیر
 * مکمل (Self-healing لحظه‌ای + جاروب دوره‌ای Scheduler) را با Time Travel
 * واقعی (نه Mock) می‌آزماید.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md.
 */
class SuspensionExpiryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    // -----------------------------------------------------------------
    // isActive(): اصلاح خودکار لحظه‌ای (Self-healing).
    // -----------------------------------------------------------------

    public function test_is_active_returns_false_while_suspension_has_not_yet_expired(): void
    {
        $user = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->addDays(3),
        ]);

        $this->assertFalse($user->isActive());
        $this->assertSame(User::STATUS_SUSPENDED, $user->fresh()->status);
    }

    /**
     * Time Travel اصلی: کاربر ۷ روز Suspend شده؛ زمان را ۸ روز به جلو
     * می‌بریم (یعنی بعد از انقضا) و isActive() را فرا می‌خوانیم. باید هم
     * true برگرداند و هم رکورد دیتابیس را واقعاً اصلاح کند (نه فقط یک
     * محاسبه موقت).
     */
    public function test_is_active_self_heals_status_after_suspension_expires(): void
    {
        $user = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->addDays(7),
        ]);

        $this->travelTo(now()->addDays(8));

        $this->assertTrue($user->isActive());

        $fresh = $user->fresh();
        $this->assertSame(User::STATUS_ACTIVE, $fresh->status);
        $this->assertNull($fresh->suspended_until);

        $this->travelBack();
    }

    public function test_is_active_self_heal_creates_an_audit_log_entry_with_null_actor(): void
    {
        $user = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->addDay(),
        ]);

        $this->travelTo(now()->addDays(2));

        $user->isActive();

        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_user_id' => null,
            'action' => 'user.suspension_auto_expired',
            'subject_type' => User::class,
            'subject_id' => $user->id,
        ]);

        $this->travelBack();
    }

    /**
     * کاربر Banned نباید تحت‌تأثیر این منطق قرار گیرد — Ban دائمی است و
     * suspended_until (که Ban هم آن را پاک می‌کند — رجوع به Revision 4
     * مورد ۵) هیچ نقشی در وضعیت Ban ندارد.
     */
    public function test_is_active_does_not_affect_a_banned_user(): void
    {
        $user = User::factory()->create(['status' => User::STATUS_BANNED]);

        $this->assertFalse($user->isActive());
        $this->assertSame(User::STATUS_BANNED, $user->fresh()->status);
    }

    /**
     * EnsureAccountActive (و بنابراین هر Route محافظت‌شده وب/API) از
     * همین isActive() عبور می‌کند — این تست سطح Endpoint واقعی را
     * می‌سنجد، نه فقط فراخوانی مستقیم متد مدل.
     */
    public function test_user_regains_access_via_middleware_after_suspension_expires_without_any_scheduler_run(): void
    {
        $user = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->addHours(2),
        ]);
        $user->assignRole('user');

        $this->travelTo(now()->addHours(3));

        $response = $this->actingAs($user)->get('/dashboard');

        $response->assertOk();
        $this->assertSame(User::STATUS_ACTIVE, $user->fresh()->status);

        $this->travelBack();
    }

    // -----------------------------------------------------------------
    // ExpireSuspensionsCommand: جاروب دوره‌ای مکمل.
    // -----------------------------------------------------------------

    public function test_scheduler_command_fixes_expired_suspensions_for_users_who_never_logged_in(): void
    {
        $expired = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->subDay(),
        ]);

        $stillSuspended = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->addDays(2),
        ]);

        $banned = User::factory()->create(['status' => User::STATUS_BANNED]);

        $this->artisan('koolbar:expire-suspensions')->assertSuccessful();

        $this->assertSame(User::STATUS_ACTIVE, $expired->fresh()->status);
        $this->assertNull($expired->fresh()->suspended_until);

        $this->assertSame(User::STATUS_SUSPENDED, $stillSuspended->fresh()->status);
        $this->assertSame(User::STATUS_BANNED, $banned->fresh()->status);
    }

    public function test_scheduler_command_is_idempotent_when_run_twice(): void
    {
        $expired = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->subDay(),
        ]);

        $this->artisan('koolbar:expire-suspensions')->assertSuccessful();
        $this->artisan('koolbar:expire-suspensions')->assertSuccessful();

        $this->assertSame(User::STATUS_ACTIVE, $expired->fresh()->status);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'user.suspension_auto_expired')
                ->where('subject_id', $expired->id)
                ->count(),
            'اجرای دوباره دستور روی کاربری که از قبل Active شده نباید Audit Log تکراری بسازد.'
        );
    }

    public function test_scheduler_command_reports_no_op_when_nothing_is_expired(): void
    {
        User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->addDays(5),
        ]);

        $this->artisan('koolbar:expire-suspensions')->assertSuccessful();
    }

    /**
     * Phase 20 Hardening، مورد 11.3: قبلاً این دستور همه ردیف‌های مطابق را
     * یک‌جا با get() (Unlocked) می‌خواند و بدون Re-check مستقیم می‌نوشت.
     * این تست دقیقاً همان مسابقه مستند در گزارش Hardening را شبیه‌سازی
     * می‌کند: کاربری که هنوز در نتیجه Query اولیه (Batch) این دستور
     * suspended دیده می‌شود، اما درست قبل از این‌که این دستور ردیف او را
     * قفل کند، توسط یک اقدام دیگر (اینجا: یک Ban) به وضعیت دیگری تغییر
     * می‌کند. رویداد Eloquent «retrieved» برای درج این نوشتن رقیب دقیقاً
     * در همان شکاف زمانی (بین Query دسته‌ای و lockForUpdate() ردیف‌به‌ردیف)
     * استفاده شده — بدون نیاز به دو Connection واقعی که SQLite این پروژه
     * برای تست از آن پشتیبانی نمی‌کند.
     */
    public function test_scheduler_command_does_not_revert_a_ban_applied_between_the_batch_read_and_the_row_lock(): void
    {
        $expired = User::factory()->create([
            'status' => User::STATUS_SUSPENDED,
            'suspended_until' => now()->subDay(),
        ]);

        $mutated = false;

        User::retrieved(function (User $model) use ($expired, &$mutated) {
            if (! $mutated && $model->is($expired)) {
                $mutated = true;

                // شبیه‌سازی یک Ban هم‌زمان که دقیقاً بین خواندن اولیه این
                // دستور (Batch Query) و قفل ردیف‌به‌ردیف آن رخ می‌دهد.
                DB::table('users')->where('id', $expired->id)->update([
                    'status' => User::STATUS_BANNED,
                    'suspended_until' => null,
                ]);
            }
        });

        try {
            $this->artisan('koolbar:expire-suspensions')->assertSuccessful();

            $this->assertSame(
                User::STATUS_BANNED,
                $expired->fresh()->status,
                'یک Ban هم‌زمان نباید توسط این جاروب به Active برگردانده شود.'
            );
            $this->assertDatabaseMissing('admin_audit_logs', [
                'action' => 'user.suspension_auto_expired',
                'subject_id' => $expired->id,
            ]);
        } finally {
            User::flushEventListeners();
        }
    }
}
