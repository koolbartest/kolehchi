<?php

namespace Tests\Unit;

use App\Models\AdminAuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * رفع اشکال Revision 3 مورد ۱۳: این تست عمداً نشان می‌دهد که قید
 * Append-only پیاده‌سازی‌شده در App\Models\AdminAuditLog فقط رویدادهای
 * Eloquent را می‌پوشاند و نوشتن مستقیم از طریق Query Builder (`DB::table`)
 * از آن عبور می‌کند. هدف این تست «رفع» این محدودیت نیست — هدف این است
 * که این محدودیت مستند و آگاهانه، با یک تست عینی هم‌راستا بماند و اگر
 * روزی به‌طور ناخواسته این رفتار عوض شد (مثلاً یک Migration جدید Trigger
 * سطح دیتابیس اضافه کرد)، این تست شکست بخورد و توجه را جلب کند.
 *
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md و KNOWN_ISSUES_R3.md.
 */
class AuditLogBypassTest extends TestCase
{
    use RefreshDatabase;

    /**
     * کنترل: نوشتن از طریق خود مدل Eloquent باید واقعاً مسدود شود
     * (یادآوری رفتار موجود، نه یک تست جدید مستقل).
     */
    public function test_eloquent_level_update_is_blocked(): void
    {
        $log = AdminAuditLog::create([
            'action' => 'test.action',
            'subject_type' => null,
            'subject_id' => null,
        ]);

        $this->expectException(\RuntimeException::class);
        $log->update(['action' => 'tampered']);
    }

    /**
     * اثبات محدودیت: همان رکورد از طریق Query Builder خام (بدون عبور از
     * Eloquent Model Events) با موفقیت تغییر می‌کند — یعنی قید Append-only
     * سطح Eloquent، به‌تنهایی، یک تضمین سطح دیتابیس نیست.
     */
    public function test_query_builder_bypasses_the_eloquent_append_only_guard(): void
    {
        $log = AdminAuditLog::create([
            'action' => 'test.action',
            'subject_type' => null,
            'subject_id' => null,
        ]);

        // این خط عمداً هیچ Exception پرتاب نمی‌کند — دقیقاً همان چیزی که
        // در docblock مدل به‌عنوان یک محدودیت شناخته‌شده مستند شده است.
        $affected = DB::table('admin_audit_logs')
            ->where('id', $log->id)
            ->update(['action' => 'tampered-via-query-builder']);

        $this->assertSame(1, $affected, 'انتظار می‌رفت Query Builder بتواند رکورد را تغییر دهد (محدودیت مستندشده).');
        $this->assertEquals('tampered-via-query-builder', DB::table('admin_audit_logs')->find($log->id)->action);
    }

    public function test_query_builder_bypasses_the_eloquent_append_only_guard_for_delete(): void
    {
        $log = AdminAuditLog::create([
            'action' => 'test.action',
            'subject_type' => null,
            'subject_id' => null,
        ]);

        $affected = DB::table('admin_audit_logs')->where('id', $log->id)->delete();

        $this->assertSame(1, $affected, 'انتظار می‌رفت Query Builder بتواند رکورد را حذف کند (محدودیت مستندشده).');
        $this->assertNull(DB::table('admin_audit_logs')->find($log->id));
    }
}
