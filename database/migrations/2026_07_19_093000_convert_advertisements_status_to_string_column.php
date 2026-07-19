<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 Slice 2 — گردش‌کار مدیریتی (Moderation Workflow).
 *
 * چرا این Migration لازم است: ستون `status` در Migration اصلی
 * (2026_07_19_090000_create_advertisements_table.php — طبق دستور صریح
 * دست‌نخورده باقی می‌ماند) به‌صورت ENUM واقعی ساخته شده بود، فقط با ۴
 * مقدار (pending_review, published, rejected, expired). دو اقدام
 * مدیریتی جدید این Slice — suspend/restore (نیازمند وضعیت «suspended»)
 * و archive (نیازمند وضعیت «archived») — به دو مقدار جدید نیاز دارند که
 * در آن ENUM نیستند.
 *
 * چرا ENUM به یک ستون string ساده تبدیل می‌شود (نه افزودن مقدار به همان
 * ENUM): این پروژه پکیج doctrine/dbal را نصب ندارد (بررسی‌شده: نه در
 * composer.json، نه در vendor/) که Schema::table(...)->enum(...)->change()
 * روی MySQL بدون آن با خطا مواجه می‌شود؛ ALTER TABLE ... MODIFY ENUM خام
 * هم مخصوص MySQL است و روی SQLite (محیط تست) قابل اجرا نیست. تبدیل به
 * یک ستون string — دقیقاً همان الگویی که همین پروژه از قبل برای
 * admin_audit_logs.action استفاده کرده (رجوع به آن Migration) — این
 * مشکل را برای همیشه حل می‌کند: اعتبار مقدار از این پس فقط در سطح
 * اپلیکیشن (ثابت Advertisement::STATUSES) اجرا می‌شود، نه در سطح Schema؛
 * افزودن وضعیت هفتم/هشتم در آینده دیگر هرگز نیازمند Migration جدید
 * نیست.
 *
 * روش (کاملاً Portable — بدون ->change()‎، بدون SQL مخصوص یک Driver):
 * ۱) افزودن یک ستون موقت string با Default 'pending_review' (ستونی
 *    کاملاً تازه، نه تغییر یک ستون موجود — پس نیازی به ->change() ندارد).
 * ۲) کپی مقدار واقعی هر ردیف از ستون ENUM قدیمی با یک دستور UPDATE ساده
 *    و استاندارد SQL (این ALTER ENUM نیست؛ یک UPDATE معمولی روی هر دو
 *    Driver یکسان کار می‌کند) — مقدار Default موقت مرحله ۱ همین‌جا با
 *    مقدار واقعی جایگزین می‌شود.
 * ۳) حذف ایندکس ترکیبی وابسته به status، سپس حذف ستون ENUM قدیمی.
 * ۴) تغییر نام ستون موقت به status (renameColumn — روی نسخه فعلی
 *    Laravel/MySQL/SQLite این پروژه بدون dbal پشتیبانی می‌شود چون فقط
 *    تغییر نام است، نه تغییر نوع/Default/Nullable یک ستون موجود).
 * ۵) بازسازی ایندکس ترکیبی دقیقاً مثل قبل.
 *
 * ایمنی داده: هیچ ردیفی در این جدول در هیچ محیط واقعی/مشترکی هنوز وجود
 * ندارد (فقط sqlite :memory: در تست، که هر بار از صفر Migrate می‌شود)،
 * اما این Migration طوری نوشته شده که حتی اگر ردیف واقعی هم وجود
 * داشت، مقدار status هر ردیف با UPDATE مرحله ۲ دقیقاً حفظ می‌شود — نه
 * Drop-and-recreate بدون کپی.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('advertisements', function (Blueprint $table) {
            $table->string('status_tmp', 20)->default('pending_review')->after('status');
        });

        DB::statement('UPDATE advertisements SET status_tmp = status');

        Schema::table('advertisements', function (Blueprint $table) {
            $table->dropIndex(['type', 'status', 'published_at']);
            $table->dropColumn('status');
        });

        Schema::table('advertisements', function (Blueprint $table) {
            $table->renameColumn('status_tmp', 'status');
        });

        Schema::table('advertisements', function (Blueprint $table) {
            $table->index(['type', 'status', 'published_at']);
        });
    }

    /**
     * بازگشت امن به ENUM اصلی (۴ مقدار). محدودیت شناخته‌شده و عمدی: اگر
     * تا لحظه اجرای این down() هر ردیفی مقدار «suspended» یا «archived»
     * داشته باشد (یعنی گردش‌کار مدیریتی این Slice واقعاً استفاده شده)،
     * دستور UPDATE پایین روی هر دو Driver عمداً با خطا شکست می‌خورد
     * (Data truncated/CHECK constraint failed) — چون آن مقادیر در ENUM
     * چهارتایی قدیم جایی ندارند. این رفتار Rollback را عمداً متوقف
     * می‌کند تا داده به‌شکل نامعتبر/خاموش خراب نشود، به‌جای تلاش برای
     * حدس یک Mapping خودکار (مثلاً suspended→rejected) که تصمیم محصول
     * نیست و نباید در یک Migration رد پا بگذارد.
     */
    public function down(): void
    {
        Schema::table('advertisements', function (Blueprint $table) {
            $table->enum('status_tmp', ['pending_review', 'published', 'rejected', 'expired'])
                ->default('pending_review')
                ->after('status');
        });

        DB::statement('UPDATE advertisements SET status_tmp = status');

        Schema::table('advertisements', function (Blueprint $table) {
            $table->dropIndex(['type', 'status', 'published_at']);
            $table->dropColumn('status');
        });

        Schema::table('advertisements', function (Blueprint $table) {
            $table->renameColumn('status_tmp', 'status');
        });

        Schema::table('advertisements', function (Blueprint $table) {
            $table->index(['type', 'status', 'published_at']);
        });
    }
};
