<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use RuntimeException;

/**
 * جدول Append-only. Revision 1 این را فقط در مستندات ادعا می‌کرد؛ Revision 2
 * آن را واقعاً در سطح Eloquent اجرا می‌کند: هر تلاش برای Update یا Delete
 * روی یک رکورد Audit موجود (چه از طریق کد اپلیکیشن و چه هر مسیر دیگری که
 * از این مدل عبور کند) یک Exception پرتاب می‌کند و متوقف می‌شود.
 * تنها راه ایجاد رکورد از طریق App\Services\AuditLogService است.
 *
 * **محدودیت شناخته‌شده و مهم (مستندشده صریح — Revision 3 مورد ۱۳):**
 * قید Append-only بالا فقط رویدادهای Eloquent (`updating`, `deleting`) را
 * می‌پوشاند. یعنی این محافظت را می‌توان با هرکدام از موارد زیر دور زد:
 *
 *   - `DB::table('admin_audit_logs')->where(...)->update([...])`
 *   - `DB::table('admin_audit_logs')->where(...)->delete()`
 *   - `DB::statement('UPDATE admin_audit_logs ...')` یا هر SQL خام مشابه
 *   - دسترسی مستقیم به دیتابیس (phpMyAdmin، mysql CLI، یک کاربر DB با
 *     دسترسی نوشتن مستقیم)
 *
 * هیچ‌کدام از این مسیرها از Eloquent Model Events عبور نمی‌کنند، پس
 * `booted()` پایین هرگز فراخوانی نمی‌شود و هیچ Exception‌ای پرتاب نمی‌شود.
 * این یک محدودیت پذیرفته‌شده Phase 1 است، نه یک باگ حل‌نشده: **کد
 * اپلیکیشن این پروژه هرگز از Query Builder خام برای نوشتن روی این جدول
 * استفاده نمی‌کند** (تنها نقطه نوشتن App\Services\AuditLogService است که
 * همیشه از طریق Eloquent `create()` عمل می‌کند)، پس این محدودیت فقط در
 * برابر یک تهدید سطح بالاتر مطرح است (کد مخرب تزریق‌شده یا دسترسی مستقیم
 * DB توسط یک اپراتور). محافظت واقعی در برابر آن سطح تهدید باید در لایه
 * دیتابیس/زیرساخت انجام شود (مثلاً: کاربر DB اپلیکیشن production فقط
 * INSERT/SELECT روی این جدول مجاز باشد، نه UPDATE/DELETE؛ یا یک DB
 * Trigger که هر UPDATE/DELETE را در سطح دیتابیس رد کند). این پیشنهاد
 * مشخص در KNOWN_ISSUES_R3.md به‌عنوان یک Hardening توصیه‌شده برای
 * Production (نه یک مسدودکننده Phase 1) ثبت شده — نوشتن آن نیازمند
 * دسترسی به موتور دیتابیس واقعی Production است و در این محیط (بدون
 * دیتابیس واقعی) قابل تولید ایمن/بدون‌حدس نیست.
 *
 * تست `tests/Unit/AuditLogBypassTest.php` این محدودیت را عمداً و آگاهانه
 * نشان می‌دهد (نه این‌که آن را «رفع» کند) تا مستندسازی بالا با رفتار
 * واقعی کد هم‌راستا بماند.
 */
class AdminAuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'actor_user_id',
        'action',
        'subject_type',
        'subject_id',
        'before_json',
        'after_json',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'before_json' => 'array',
            'after_json' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new RuntimeException('Audit log records are append-only and cannot be updated.');
        });

        static::deleting(function () {
            throw new RuntimeException('Audit log records are append-only and cannot be deleted.');
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
