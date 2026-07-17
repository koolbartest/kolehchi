<?php

namespace Tests\Unit;

use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * رفع اشکال Revision 4 مورد ۱: فایل‌های ترجمه به مسیر استاندارد Laravel
 * 11+ (`lang/fa`, `lang/en` در ریشه پروژه، نه `resources/lang`) منتقل
 * شدند؛ این تست تضمین می‌کند که Laravel واقعاً همین مسیر جدید را پیدا
 * می‌کند و کلیدها به متن واقعی ترجمه می‌شوند — نه این‌که هنگام نبود فایل
 * (مسیر اشتباه)، خود Key به‌عنوان خروجی برگردد (رفتار پیش‌فرض Laravel
 * وقتی ترجمه‌ای یافت نمی‌شود).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN_R4.md.
 */
class LocalizationTest extends TestCase
{
    public function test_admin_users_key_returns_real_persian_translation_not_the_key_itself(): void
    {
        App::setLocale('fa');

        $translated = __('admin.users');

        $this->assertNotEquals('admin.users', $translated);
        $this->assertEquals('کاربران', $translated);
    }

    public function test_admin_users_key_returns_real_english_translation_when_locale_is_en(): void
    {
        App::setLocale('en');

        $translated = __('admin.users');

        $this->assertNotEquals('admin.users', $translated);
        $this->assertEquals('Users', $translated);
    }

    /**
     * بررسی این‌که فایل‌های ترجمه واقعاً از مسیر جدید (`lang_path()`،
     * پیش‌فرض `base_path('lang')`) بارگذاری می‌شوند، نه از یک مسیر قدیمی
     * فراموش‌شده.
     */
    public function test_translation_files_are_loaded_from_the_standard_lang_path(): void
    {
        $this->assertFileExists(lang_path('fa/admin.php'));
        $this->assertFileExists(lang_path('en/admin.php'));
        $this->assertFileExists(lang_path('fa/validation.php'));
        $this->assertFileExists(lang_path('en/validation.php'));
        $this->assertDirectoryDoesNotExist(resource_path('lang'), 'فایل‌های ترجمه نباید دیگر در resources/lang باقی مانده باشند.');
    }

    public function test_a_nonexistent_translation_key_falls_back_to_the_key_itself(): void
    {
        // این تست عمداً رفتار «Key نامعتبر» را می‌سنجد تا تفاوت روشنی با
        // تست‌های بالا (کلید معتبر) وجود داشته باشد.
        $this->assertEquals('admin.a_key_that_definitely_does_not_exist', __('admin.a_key_that_definitely_does_not_exist'));
    }

    /**
     * پیام‌های Validation فارسی باید واقعاً از lang/fa/validation.php
     * بیایند، نه پیام پیش‌فرض انگلیسی Laravel.
     */
    public function test_validation_messages_are_in_persian_by_default(): void
    {
        App::setLocale('fa');

        $validator = validator(['email' => ''], ['email' => 'required|email']);

        $this->assertTrue($validator->fails());
        $message = $validator->errors()->first('email');

        $this->assertStringContainsString('الزامی', $message);
        $this->assertStringNotContainsString('required', $message);
    }

    public function test_validation_attribute_names_are_translated_to_persian(): void
    {
        App::setLocale('fa');

        $validator = validator(['email' => ''], ['email' => 'required']);
        $message = $validator->errors()->first('email');

        // پیام باید حاوی «ایمیل» (نام فارسی Attribute) باشد، نه کلمه
        // انگلیسی «email».
        $this->assertStringContainsString('ایمیل', $message);
    }
}
