<?php

namespace Tests\Feature\Profile;

use App\Http\Livewire\Profile\CompleteProfile;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Nnjeim\World\Models\Country as WorldCountry;
use Tests\TestCase;

/**
 * پوشش «phone normalization and duplicate phone» — رفع اشکال Revision 1:
 * پیام خطای Database خام به‌جای پیام کاربرپسند فارسی. بررسی می‌شود که
 * دو فرمت متفاوت از یک شماره یکسان به‌عنوان تکراری تشخیص داده شوند.
 *
 * Kolehchi registration redesign Slice 3: phone moved out of initial
 * registration into App\Http\Livewire\Profile\CompleteProfile (see
 * Tests\Feature\Auth\RegistrationTest docblock and Tests\Feature\Profile\
 * CompleteProfileTest). These three tests were skipped during Slice 1
 * pending that move — now restored against the actual write path.
 */
class PhoneDuplicateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        WorldCountry::create([
            'iso2' => 'CA',
            'name' => 'Canada',
            'status' => 1,
            'phone_code' => '1',
            'iso3' => 'CAN',
            'region' => 'Americas',
            'subregion' => 'Northern America',
        ]);
    }

    private function makeVerifiedUser(array $overrides = []): User
    {
        $user = User::factory()->create($overrides);
        $user->assignRole('user');

        return $user;
    }

    public function test_completing_profile_with_differently_formatted_duplicate_phone_is_rejected(): void
    {
        $existing = $this->makeVerifiedUser();
        $existing->phone = '+1 (604) 555-0199';
        $existing->save();

        $newUser = $this->makeVerifiedUser();

        Livewire::actingAs($newUser)
            ->test(CompleteProfile::class)
            ->set('phone', '+1-604-555-0199') // فرمت متفاوت، شماره یکسان
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasErrors(['phone']);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۲ (سناریوی دقیق گزارش‌شده در بازبینی):
     * یک شماره با «+» ابتدایی و همان شماره دقیقاً بدون «+» باید به‌عنوان
     * تکراری شناسایی شوند، نه این‌که دو حساب جدا بسازند.
     */
    public function test_phone_with_and_without_leading_plus_is_treated_as_the_same_number(): void
    {
        $existing = $this->makeVerifiedUser();
        $existing->phone = '+16045550199';
        $existing->save();

        $newUser = $this->makeVerifiedUser();

        Livewire::actingAs($newUser)
            ->test(CompleteProfile::class)
            ->set('phone', '16045550199') // همان رقم‌ها، بدون +
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasErrors(['phone']);
    }

    /**
     * رفع اشکال Revision 3 مورد ۱۲: ارقام فارسی باید همان شماره لاتین
     * معادل را تشخیص دهند، نه یک شماره «جدید».
     */
    public function test_phone_with_persian_digits_is_treated_as_the_same_number_as_ascii_equivalent(): void
    {
        $existing = $this->makeVerifiedUser();
        $existing->phone = '+16045550199';
        $existing->save();

        $newUser = $this->makeVerifiedUser();

        Livewire::actingAs($newUser)
            ->test(CompleteProfile::class)
            ->set('phone', '+۱۶۰۴۵۵۵۰۱۹۹') // همان شماره با ارقام فارسی
            ->set('country_code', 'CA')
            ->call('save')
            ->assertHasErrors(['phone']);
    }

    // نکته: دو تست قبلی این فایل («profile update rejects duplicate
    // phone»/«user can update own phone to same value») حذف شدند — طبق
    // قرارداد محصول تازه، phone دیگر از طریق EditProfile::save() اصلاً
    // قابل‌ویرایش نیست (Locked)، پس UniquePhoneNumber دیگر در آن مسیر
    // فراخوانی نمی‌شود. اعتبارسنجی تکراری‌بودن Phone اکنون در لحظهٔ
    // تکمیل پروفایل (CompleteProfile) است — همان‌طور که سه تست بالا
    // پوشش می‌دهند.
}
