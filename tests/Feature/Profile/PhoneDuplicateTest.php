<?php

namespace Tests\Feature\Profile;

use App\Http\Livewire\Profile\EditProfile;
use App\Models\Profile;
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

    public function test_profile_update_rejects_duplicate_phone_with_clear_persian_message(): void
    {
        $existing = User::factory()->create();
        $existing->phone = '6045550199';
        $existing->save();

        $user = User::factory()->create();
        $user->assignRole('user');
        Profile::factory()->create(['user_id' => $user->id]);

        $result = Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', $user->name)
            ->set('phone', '(604) 555-0199')
            ->call('save');

        $result->assertHasErrors(['phone']);
        $this->assertEquals(
            __('profile.phone_duplicate'),
            $result->errors()->first('phone')
        );
    }

    public function test_user_can_update_own_phone_to_same_value_without_duplicate_error(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $user->phone = '6045550199';
        $user->save();
        Profile::factory()->create(['user_id' => $user->id]);

        Livewire::actingAs($user)
            ->test(EditProfile::class)
            ->set('display_name', $user->name)
            ->set('phone', '604-555-0199') // همان شماره، فرمت متفاوت
            ->call('save')
            ->assertHasNoErrors();
    }
}
