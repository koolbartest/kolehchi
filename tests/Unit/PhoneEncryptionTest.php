<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

/**
 * پوشش SECURITY_PRIVACY_BASELINE.md بخش 3: شماره تلفن باید رمزنگاری‌شده
 * ذخیره شود و hash برای Unique Check جدا نگهداری شود؛ مقدار خام هرگز در
 * $attributes خام قابل مشاهده نباشد (فیلد phone_encrypted/phone_hash در
 * $hidden مدل User قرار دارند).
 *
 * این تست به Container (Crypt Facade با APP_KEY) نیاز دارد، به همین دلیل
 * از Tests\TestCase (نه PHPUnit\Framework\TestCase خالص) استفاده می‌کند؛
 * نیازی به Database Query ندارد.
 *
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class PhoneEncryptionTest extends TestCase
{
    public function test_phone_attribute_is_encrypted_and_hashed_on_set(): void
    {
        $user = new User();
        $user->phone = '+1 (604) 555-0199';

        $this->assertNotEquals('+1 (604) 555-0199', $user->getAttributes()['phone_encrypted']);
        $this->assertEquals(hash('sha256', '+16045550199'), $user->getAttributes()['phone_hash']);
        $this->assertEquals('+16045550199', $user->phone);
    }

    public function test_null_phone_clears_both_fields(): void
    {
        $user = new User();
        $user->phone = '+16045550199';
        $user->phone = null;

        $this->assertNull($user->getAttributes()['phone_encrypted']);
        $this->assertNull($user->getAttributes()['phone_hash']);
        $this->assertNull($user->phone);
    }

    public function test_phone_and_phone_hash_are_hidden_from_array_output(): void
    {
        $user = new User(['name' => 'Test', 'email' => 'test@example.test']);
        $user->phone = '+16045550199';

        $array = $user->toArray();

        $this->assertArrayNotHasKey('phone_encrypted', $array);
        $this->assertArrayNotHasKey('phone_hash', $array);
    }
}
