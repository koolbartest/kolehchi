<?php

namespace Tests\Feature\Console;

use App\Models\AdminAuditLog;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * پوشش «owner command creates exactly one verified active owner» — طبق
 * سند منبع: «Seed کردن Owner اولیه از Environment Variable یا command امن،
 * نه اطلاعات Hard-coded». همچنین بررسی تضمین تک‌بودن Owner (Revision 2).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class SeedOwnerCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Config::set('koolbar.owner_email', 'owner@example.test');
        Config::set('koolbar.owner_name', 'Platform Owner');
    }

    public function test_command_creates_exactly_one_verified_active_owner(): void
    {
        $this->artisan('koolbar:seed-owner')
            ->expectsQuestion('رمز عبور Owner را وارد کنید (حداقل ۱۰ کاراکتر، حروف بزرگ/کوچک و عدد):', 'StrongPass123')
            ->expectsQuestion('رمز عبور را دوباره وارد کنید:', 'StrongPass123')
            ->assertExitCode(0);

        $owners = User::role('owner')->get();

        $this->assertCount(1, $owners);

        $owner = $owners->first();
        $this->assertEquals('owner@example.test', $owner->email);
        $this->assertNotNull($owner->email_verified_at, 'Owner must be email_verified.');
        $this->assertEquals(User::STATUS_ACTIVE, $owner->status);
        $this->assertNotNull($owner->profile);

        // رفع اشکال Revision 3 مورد ۱۳: ساخت Owner باید در Audit Log ثبت شود.
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'owner.create',
            'subject_type' => User::class,
            'subject_id' => $owner->id,
        ]);
    }

    public function test_command_refuses_to_create_second_owner_without_force(): void
    {
        $this->artisan('koolbar:seed-owner')
            ->expectsQuestion('رمز عبور Owner را وارد کنید (حداقل ۱۰ کاراکتر، حروف بزرگ/کوچک و عدد):', 'StrongPass123')
            ->expectsQuestion('رمز عبور را دوباره وارد کنید:', 'StrongPass123')
            ->assertExitCode(0);

        Config::set('koolbar.owner_email', 'second-owner@example.test');

        $this->artisan('koolbar:seed-owner')
            ->assertExitCode(1);

        $this->assertCount(1, User::role('owner')->get());
    }

    public function test_forcing_new_owner_removes_role_from_previous_owner_ensuring_single_owner(): void
    {
        $this->artisan('koolbar:seed-owner')
            ->expectsQuestion('رمز عبور Owner را وارد کنید (حداقل ۱۰ کاراکتر، حروف بزرگ/کوچک و عدد):', 'StrongPass123')
            ->expectsQuestion('رمز عبور را دوباره وارد کنید:', 'StrongPass123')
            ->assertExitCode(0);

        $firstOwner = User::role('owner')->first();

        Config::set('koolbar.owner_email', 'second-owner@example.test');

        $this->artisan('koolbar:seed-owner --force')
            ->expectsQuestion('رمز عبور Owner را وارد کنید (حداقل ۱۰ کاراکتر، حروف بزرگ/کوچک و عدد):', 'StrongPass456')
            ->expectsQuestion('رمز عبور را دوباره وارد کنید:', 'StrongPass456')
            ->assertExitCode(0);

        $owners = User::role('owner')->get();

        $this->assertCount(1, $owners, 'Exactly one Owner must exist after forced replacement.');
        $this->assertEquals('second-owner@example.test', $owners->first()->email);
        $this->assertFalse($firstOwner->fresh()->hasRole('owner'));

        // رفع اشکال Revision 3 مورد ۱۳: هم ساخت Owner جدید و هم حذف نقش
        // Owner از Owner قبلی («Transfer») باید در Audit Log ثبت شوند —
        // این حساس‌ترین عملیات کل سیستم است و قبلاً هیچ رد‌پایی نداشت.
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'owner.create',
            'subject_type' => User::class,
            'subject_id' => $owners->first()->id,
        ]);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'owner.transfer_out',
            'subject_type' => User::class,
            'subject_id' => $firstOwner->id,
        ]);

        $transferLog = AdminAuditLog::where('action', 'owner.transfer_out')
            ->where('subject_id', $firstOwner->id)
            ->first();
        $this->assertEquals('second-owner@example.test', $transferLog->after_json['new_owner_email']);
    }
}
