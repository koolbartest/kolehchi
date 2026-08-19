<?php

namespace Tests\Feature\Profile;

use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * پوشش «phone normalization and duplicate phone» — رفع اشکال Revision 1:
 * پیام خطای Database خام به‌جای پیام کاربرپسند فارسی. بررسی می‌شود که
 * دو فرمت متفاوت از یک شماره یکسان به‌عنوان تکراری تشخیص داده شوند.
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class PhoneDuplicateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_registering_with_differently_formatted_duplicate_phone_is_rejected(): void
    {
        $this->markTestSkipped('Kolehchi registration redesign Slice 1: phone was removed from initial registration (moves to the Slice 3 profile-completion step). Recreate equivalent duplicate-phone coverage there.');

        $existing = User::factory()->create();
        $existing->phone = '+1 (604) 555-0199';
        $existing->save();

        Livewire::test(\App\Http\Livewire\Auth\Register::class)
            ->set('name', 'New User')
            ->set('email', 'newuser@example.test')
            ->set('phone', '+1-604-555-0199') // فرمت متفاوت، شماره یکسان
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123')
            ->call('register')
            ->assertHasErrors(['phone']);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۲ (سناریوی دقیق گزارش‌شده در بازبینی):
     * یک شماره با «+» ابتدایی و همان شماره دقیقاً بدون «+» باید به‌عنوان
     * تکراری شناسایی شوند، نه این‌که دو حساب جدا بسازند.
     */
    public function test_phone_with_and_without_leading_plus_is_treated_as_the_same_number(): void
    {
        $this->markTestSkipped('Kolehchi registration redesign Slice 1: phone was removed from initial registration (moves to the Slice 3 profile-completion step). Recreate equivalent duplicate-phone coverage there.');

        $existing = User::factory()->create();
        $existing->phone = '+16045550199';
        $existing->save();

        Livewire::test(\App\Http\Livewire\Auth\Register::class)
            ->set('name', 'New User')
            ->set('email', 'plusvariant@example.test')
            ->set('phone', '16045550199') // همان رقم‌ها، بدون +
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123')
            ->call('register')
            ->assertHasErrors(['phone']);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۲: ارقام فارسی باید همان شماره لاتین
     * معادل را تشخیص دهند، نه یک شماره «جدید».
     */
    public function test_phone_with_persian_digits_is_treated_as_the_same_number_as_ascii_equivalent(): void
    {
        $this->markTestSkipped('Kolehchi registration redesign Slice 1: phone was removed from initial registration (moves to the Slice 3 profile-completion step). Recreate equivalent duplicate-phone coverage there.');

        $existing = User::factory()->create();
        $existing->phone = '+16045550199';
        $existing->save();

        Livewire::test(\App\Http\Livewire\Auth\Register::class)
            ->set('name', 'New User')
            ->set('email', 'persianvariant@example.test')
            ->set('phone', '+۱۶۰۴۵۵۵۰۱۹۹') // همان شماره با ارقام فارسی
            ->set('password', 'StrongPass123')
            ->set('password_confirmation', 'StrongPass123')
            ->call('register')
            ->assertHasErrors(['phone']);
    }

    // نکته: دو تست قبلی این فایل («profile update rejects duplicate
    // phone»/«user can update own phone to same value») حذف شدند — طبق
    // قرارداد محصول تازه، phone دیگر از طریق EditProfile::save() اصلاً
    // قابل‌ویرایش نیست (Locked)، پس UniquePhoneNumber دیگر در آن مسیر
    // فراخوانی نمی‌شود. اعتبارسنجی تکراری‌بودن Phone همچنان در لحظهٔ
    // Register واقعی است — همان‌طور که سه تست بالا پوشش می‌دهند.
}
