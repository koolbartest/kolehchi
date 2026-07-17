<?php

namespace Tests\Unit;

use App\Support\PhoneNormalizer;
use PHPUnit\Framework\TestCase;

/**
 * پوشش نرمال‌سازی یکپارچه شماره تلفن (رفع اشکال Revision 1: چند
 * Normalizer ناهماهنگ در نقاط مختلف پروژه). به‌روزشده در Revision 3
 * (رجوع به TD-009 در TECHNICAL_DECISIONS.md): فرمت Canonical اکنون همیشه
 * با «+» شروع می‌شود و ارقام فارسی/عربی هم پشتیبانی می‌شوند.
 * وضعیت اجرا: Not Executed.
 */
class PhoneNormalizerTest extends TestCase
{
    public function test_spaces_parentheses_and_dashes_are_removed(): void
    {
        $this->assertEquals('+16045550199', PhoneNormalizer::normalize('+1 (604) 555-0199'));
        $this->assertEquals('+16045550199', PhoneNormalizer::normalize('+1-604-555-0199'));
        $this->assertEquals('+6045550199', PhoneNormalizer::normalize('604 555 0199'));
    }

    public function test_different_formats_of_same_number_normalize_identically(): void
    {
        $a = PhoneNormalizer::normalize('+1 (604) 555-0199');
        $b = PhoneNormalizer::normalize('+16045550199');
        $c = PhoneNormalizer::normalize('+1-604-555-0199');

        $this->assertEquals($a, $b);
        $this->assertEquals($b, $c);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۲ (اشکال اصلی گزارش‌شده): یک شماره با «+»
     * و همان شماره دقیقاً بدون «+» باید به یک مقدار Canonical یکسان
     * Normalize شوند — نه دو مقدار متفاوت که می‌توانستند دو حساب جدا بسازند.
     */
    public function test_same_digits_with_and_without_leading_plus_normalize_identically(): void
    {
        $withPlus = PhoneNormalizer::normalize('+16045550199');
        $withoutPlus = PhoneNormalizer::normalize('16045550199');

        $this->assertEquals($withPlus, $withoutPlus);
        $this->assertEquals('+16045550199', $withPlus);
        $this->assertEquals('+16045550199', $withoutPlus);
        $this->assertEquals(PhoneNormalizer::hash($withPlus), PhoneNormalizer::hash($withoutPlus));
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۲: تبدیل ارقام فارسی به لاتین قبل از
     * نرمال‌سازی.
     */
    public function test_persian_digits_are_converted_to_ascii(): void
    {
        // ۰۶۰۴۵۵۵۰۱۹۹ با ارقام فارسی، معادل 06045550199 لاتین.
        $persian = PhoneNormalizer::normalize('۰۶۰۴۵۵۵۰۱۹۹');

        $this->assertEquals('+06045550199', $persian);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۲: تبدیل ارقام عربی-هندی (٠-٩) به لاتین.
     */
    public function test_arabic_indic_digits_are_converted_to_ascii(): void
    {
        $arabic = PhoneNormalizer::normalize('٠٦٠٤٥٥٥٠١٩٩');

        $this->assertEquals('+06045550199', $arabic);
    }

    /**
     * شماره‌ای که با ارقام فارسی و «+» نوشته شده، باید دقیقاً همان
     * Canonical شماره لاتین معادلش باشد.
     */
    public function test_persian_digits_with_plus_normalize_same_as_ascii_equivalent(): void
    {
        $persian = PhoneNormalizer::normalize('+۱۶۰۴۵۵۵۰۱۹۹');
        $ascii = PhoneNormalizer::normalize('+16045550199');

        $this->assertEquals($ascii, $persian);
    }

    public function test_hash_is_deterministic_for_normalized_value(): void
    {
        $normalized = PhoneNormalizer::normalize('+1 (604) 555-0199');

        $this->assertEquals(hash('sha256', $normalized), PhoneNormalizer::hash($normalized));
        $this->assertEquals(PhoneNormalizer::hash($normalized), PhoneNormalizer::hash($normalized));
    }

    public function test_valid_format_detection(): void
    {
        $this->assertTrue(PhoneNormalizer::isValidFormat('+16045550199'));
        $this->assertTrue(PhoneNormalizer::isValidFormat('+6045550199'));
        $this->assertFalse(PhoneNormalizer::isValidFormat('6045550199'), 'فرمت Canonical باید همیشه با + شروع شود.');
        $this->assertFalse(PhoneNormalizer::isValidFormat('+123'));
        $this->assertFalse(PhoneNormalizer::isValidFormat('abc'));
    }

    public function test_empty_input_normalizes_to_empty_string(): void
    {
        $this->assertEquals('', PhoneNormalizer::normalize(''));
        $this->assertEquals('', PhoneNormalizer::normalize('   '));
        $this->assertEquals('', PhoneNormalizer::normalize('+'));
    }
}
