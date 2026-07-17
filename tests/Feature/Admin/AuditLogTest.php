<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\UserManagement;
use App\Models\AdminAuditLog;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش ADM-006 / Audit Log پایه + قاعده Append-only واقعی (Revision 2).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_suspending_user_creates_audit_log_entry(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('user');

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('suspend', $target->id, 'گزارش تکراری');

        $this->assertDatabaseHas('admin_audit_logs', [
            'actor_user_id' => $admin->id,
            'action' => 'user.suspend',
            'subject_type' => User::class,
            'subject_id' => $target->id,
        ]);

        $this->assertEquals('suspended', $target->fresh()->status);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۰: قبلاً این تست فرض می‌کرد یک Admin
     * ساده (بدون هیچ Permission واقعی) می‌تواند Ban کند — که با
     * UserPolicy::ban() (نیازمند `hasAnyRole(['owner','super_admin'])`
     * یا `hasRole('admin') && can('ban-users')`) و تصمیم صریح RoleSeeder
     * («در Phase 1 هیچ Permission خودکار به هیچ نقشی داده نمی‌شود»)
     * متناقض بود؛ در اجرای واقعی این تست با 403 شکست می‌خورد، نه با
     * موفقیت فرضی که این فایل ادعا می‌کرد. اکنون Permission لازم صریحاً
     * در همین تست به actor داده می‌شود — دقیقاً همان مسیری که یک Owner/
     * Super Admin واقعی برای اعطای این توانایی به یک Admin خاص طی می‌کند
     * (رجوع به REVIEW_FIXES_R3.md مورد ۱۰). این باعث می‌شود این تست
     * دوباره واقعاً چیزی را که ادعا می‌کند (عدم ذخیره Password خام در
     * Audit Log هنگام Ban) بسنجد، نه یک 403 پنهان.
     */
    public function test_audit_log_never_stores_raw_password_field(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('ban-users');

        $target = User::factory()->create();
        $target->assignRole('user');

        // Ban دائم اکنون نیازمند Password Confirmation است (Revision 2 — رجوع به TD Re-authentication).
        session(['auth.password_confirmed_at' => time()]);

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('ban', $target->id, 'scam report')
            ->assertHasNoErrors();

        $log = AdminAuditLog::where('action', 'user.ban')->first();

        $this->assertNotNull($log);
        $this->assertArrayNotHasKey('password', $log->after_json ?? []);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۰ (تکمیلی): تست متقارن صریح که رفتار
     * «بدون Permission» را هم می‌سنجد — Admin ساده بدون `ban-users` باید
     * واقعاً Forbidden بگیرد، نه این‌که رفتار نامشخص باشد.
     */
    public function test_admin_without_ban_users_permission_cannot_ban(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $target = User::factory()->create();
        $target->assignRole('user');

        session(['auth.password_confirmed_at' => time()]);

        Livewire::actingAs($admin)
            ->test(UserManagement::class)
            ->call('ban', $target->id, 'scam report')
            ->assertForbidden();

        $this->assertNull(AdminAuditLog::where('action', 'user.ban')->first());
        $this->assertEquals('active', $target->fresh()->status);
    }

    /**
     * Revision 2 — Audit Log باید واقعاً Append-only باشد در سطح Eloquent،
     * نه فقط طبق مستندات (رفع اشکال گزارش‌شده در بازبینی مستقل).
     */
    public function test_audit_records_cannot_be_updated_or_deleted(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $log = AdminAuditLog::create([
            'actor_user_id' => $admin->id,
            'action' => 'user.suspend',
            'subject_type' => User::class,
            'subject_id' => 999,
        ]);

        $this->expectException(\RuntimeException::class);
        $log->update(['action' => 'tampered']);
    }

    public function test_audit_records_cannot_be_deleted(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        $log = AdminAuditLog::create([
            'actor_user_id' => $admin->id,
            'action' => 'user.ban',
            'subject_type' => User::class,
            'subject_id' => 999,
        ]);

        $this->expectException(\RuntimeException::class);
        $log->delete();
    }

    public function test_redaction_is_recursive_for_nested_sensitive_keys(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        app(\App\Services\AuditLogService::class)->log(
            $admin,
            'test.nested_redaction',
            User::class,
            1,
            null,
            ['profile' => ['phone' => '+16045550199', 'display_name' => 'ok']],
        );

        $log = AdminAuditLog::where('action', 'test.nested_redaction')->first();

        $this->assertEquals('[REDACTED]', $log->after_json['profile']['phone']);
        $this->assertEquals('ok', $log->after_json['profile']['display_name']);
    }
}
