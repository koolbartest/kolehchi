<?php

namespace App\Support;

/**
 * نرمال‌سازی یکپارچه شماره تلفن — تنها نقطه‌ای که فرمت شماره تلفن را
 * تعیین می‌کند. باید توسط User Model، Livewire Components، API Controllers
 * و Testها به‌طور یکسان استفاده شود (رفع اشکال «چند Normalizer ناهماهنگ»
 * که در بازبینی مستقل Revision 1 گزارش شد).
 *
 * رفع اشکال Revision 3 مورد ۱۲ (تصمیم مستندشده — رجوع به TD-009 در
 * TECHNICAL_DECISIONS.md):
 *
 * ۱) **فرمت Canonical واحد**: نسخه قبلی این کلاس فقط «+» ابتدایی موجود در
 *    ورودی را حفظ می‌کرد، یعنی «+16045550199» و «16045550199» (دقیقاً
 *    همان رقم‌ها، فقط با/بدون +) به دو مقدار Normalize *متفاوت* تبدیل
 *    می‌شدند و در نتیجه دو Hash متفاوت می‌ساختند — یعنی می‌توانستند دو
 *    حساب کاملاً جدا با همان شماره واقعی بسازند (نقض مستقیم الزام
 *    Unique). اکنون فرمت Canonical همیشه **با یک «+» ابتدایی** است
 *    (سبک E.164)؛ اگر ورودی «+» نداشته باشد، اضافه می‌شود. یعنی حالا هر
 *    دو ورودی بالا دقیقاً به «+16045550199» Normalize می‌شوند.
 *
 * ۲) **تبدیل ارقام فارسی/عربی**: ارقام فارسی (۰-۹) و عربی-هندی (٠-٩) قبل
 *    از حذف کاراکترهای غیرعددی به معادل لاتین (0-9) تبدیل می‌شوند، تا
 *    کاربری که با صفحه‌کلید فارسی شماره وارد کرده هم به همان شماره واقعی
 *    (نه یک رشته خالی یا ناقص) Normalize شود.
 *
 * **محدودیت شناخته‌شده و عمدی (مستندشده در TD-009):** این پیاده‌سازی یک
 * Parser واقعی شماره تلفن بین‌المللی (مثل کتابخانه libphonenumber) نیست؛
 * صرفاً ارقام را نگه می‌دارد و یک «+» ابتدایی تضمین می‌کند. یعنی
 * «6045550199» (بدون کد کشور) و «+16045550199» (با کد کشور 1) هنوز دو
 * رشته متفاوت محسوب می‌شوند، چون از نظر رشته‌ای واقعاً متفاوتند و بدون
 * دانستن کد کشور پیش‌فرض کاربر نمی‌توان با اطمینان آن‌ها را یکی فرض کرد؛
 * این تصمیم آگاهانه، برای جلوگیری از یکی‌کردن اشتباه دو شماره واقعاً
 * متفاوت (False Positive) گرفته شده. افزودن یک کتابخانه Parsing کامل
 * (که کد کشور پیش‌فرض هم نیاز دارد) خارج از Scope این اصلاح مشخص است و
 * باید به‌عنوان یک تصمیم فنی جداگانه (ADR جدید) در فاز بعدی بررسی شود.
 */
final class PhoneNormalizer
{
    private const PERSIAN_DIGITS = ['۰', '۱', '۲', '۳', '۴', '۵', '۶', '۷', '۸', '۹'];

    private const ARABIC_INDIC_DIGITS = ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩'];

    private const ASCII_DIGITS = ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'];

    /**
     * فاصله، پرانتز، خط تیره و نقطه حذف می‌شوند؛ ارقام فارسی/عربی به لاتین
     * تبدیل می‌شوند؛ نتیجه همیشه با «+» شروع می‌شود (مگر ورودی کاملاً
     * خالی از رقم باشد).
     */
    public static function normalize(string $raw): string
    {
        $trimmed = trim($raw);
        $withAsciiDigits = self::convertNonAsciiDigitsToAscii($trimmed);
        $digitsOnly = preg_replace('/\D+/', '', $withAsciiDigits) ?? '';

        if ($digitsOnly === '') {
            return '';
        }

        return '+'.$digitsOnly;
    }

    public static function isValidFormat(string $normalized): bool
    {
        // فرمت Canonical همیشه با «+» شروع می‌شود؛ حداقل ۸ و حداکثر ۱۵ رقم
        // بعد از آن (استاندارد بین‌المللی E.164).
        return (bool) preg_match('/^\+[0-9]{8,15}$/', $normalized);
    }

    public static function hash(string $normalized): string
    {
        return hash('sha256', $normalized);
    }

    private static function convertNonAsciiDigitsToAscii(string $value): string
    {
        $value = str_replace(self::PERSIAN_DIGITS, self::ASCII_DIGITS, $value);

        return str_replace(self::ARABIC_INDIC_DIGITS, self::ASCII_DIGITS, $value);
    }
}
