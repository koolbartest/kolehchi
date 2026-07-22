<?php

namespace Tests\Feature\TravelerVerification;

use App\Http\Livewire\TravelerVerifications\Create;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 10C-B — پوشش فرم وب ثبت درخواست احرازهویت مسافر. این
 * Component هیچ منطق Status/مالکیت/مجوزدهی خودش ندارد (رجوع به docblock
 * Create) — این تست تمرکزش روی سیم‌کشی UI، مرزهای امنیتی، و قید
 * سخت‌گیرانه‌تر مالکیت/نوع آگهی مرتبط است، نه تکرار پوشش کامل
 * TravelerVerificationServiceTest (Slice 10A).
 */
class TravelerVerificationCreateUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function baseFields(): array
    {
        return [
            'originCountry' => 'CA',
            'originCity' => 'Vancouver',
            'destinationCountry' => 'IR',
            'destinationCity' => 'Tehran',
            'flightDate' => now()->addDays(10)->toDateString(),
            'contactPhone' => '+16045550100',
            'notes' => 'Test note',
        ];
    }

    private function fillAndSave($component, array $fields)
    {
        foreach ($fields as $property => $value) {
            $component->set($property, $value);
        }

        return $component->call('save');
    }

    // -----------------------------------------------------------------
    // دسترسی
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/traveler-verifications/create')->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/traveler-verifications/create')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/traveler-verifications/create')->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/traveler-verifications/create')->assertForbidden();
    }

    public function test_verified_active_user_can_open_the_page(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/traveler-verifications/create');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('traveler_verifications.create_title'));
    }

    // -----------------------------------------------------------------
    // ثبت موفق
    // -----------------------------------------------------------------

    public function test_successful_submission_results_in_pending_status(): void
    {
        $user = $this->makeUser();

        $component = $this->fillAndSave(
            Livewire::actingAs($user)->test(Create::class),
            $this->baseFields()
        );

        $component->assertRedirect(route('traveler-verifications.mine'));

        $verification = TravelerVerification::where('origin_city', 'Vancouver')->firstOrFail();
        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->status);
        $this->assertSame($user->id, $verification->user_id);
    }

    public function test_submission_without_linked_advertisement_leaves_it_null(): void
    {
        $user = $this->makeUser();

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $this->baseFields());

        $verification = TravelerVerification::where('origin_city', 'Vancouver')->firstOrFail();
        $this->assertNull($verification->advertisement_id);
    }

    public function test_can_link_own_traveler_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->for($user)->create(['type' => Advertisement::TYPE_TRAVELER]);

        $fields = $this->baseFields();
        $fields['advertisementId'] = (string) $advertisement->id;

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $verification = TravelerVerification::where('origin_city', 'Vancouver')->firstOrFail();
        $this->assertSame($advertisement->id, $verification->advertisement_id);
    }

    // -----------------------------------------------------------------
    // اعتبارسنجی
    // -----------------------------------------------------------------

    public function test_validation_requires_flight_date(): void
    {
        $user = $this->makeUser();

        $fields = $this->baseFields();
        unset($fields['flightDate']);

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['flightDate' => 'required']);
    }

    public function test_cannot_link_another_users_advertisement(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $advertisement = Advertisement::factory()->for($other)->create(['type' => Advertisement::TYPE_TRAVELER]);

        $fields = $this->baseFields();
        $fields['advertisementId'] = (string) $advertisement->id;

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['advertisementId']);
        $this->assertDatabaseMissing('traveler_verifications', ['origin_city' => 'Vancouver']);
    }

    public function test_cannot_link_a_non_traveler_type_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->for($user)->create(['type' => Advertisement::TYPE_CARGO]);

        $fields = $this->baseFields();
        $fields['advertisementId'] = (string) $advertisement->id;

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['advertisementId']);
        $this->assertDatabaseMissing('traveler_verifications', ['origin_city' => 'Vancouver']);
    }

    // -----------------------------------------------------------------
    // محافظت در برابر دستکاری
    // -----------------------------------------------------------------

    public function test_manipulated_user_id_and_status_properties_have_no_effect(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class);

        foreach ($this->baseFields() as $property => $value) {
            $component->set($property, $value);
        }

        try {
            $component->set('user_id', $other->id);
            $component->set('status', TravelerVerification::STATUS_APPROVED);
        } catch (\Throwable) {
            // انتظار می‌رود: Livewire ممکن است این Property های ناموجود را رد کند.
        }

        $component->call('save')->assertRedirect(route('traveler-verifications.mine'));

        $verification = TravelerVerification::where('origin_city', 'Vancouver')->firstOrFail();

        $this->assertSame($user->id, $verification->user_id);
        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->status);
    }

    // -----------------------------------------------------------------
    // بدون فیلد Airline/آپلود/پرداخت
    // -----------------------------------------------------------------

    public function test_component_has_no_airline_upload_or_payment_properties(): void
    {
        // جست‌وجوی نماد واقعی PHP (Property)، نه صرفاً کلمه — چون Docblock
        // این کلاس عمداً و به‌درستی دلیل نبود این فیلدها را در نثر توضیح
        // می‌دهد؛ آنچه این تست واقعاً باید رد کند یک Property واقعی است،
        // نه توضیح مستندسازی (همان الگوی AdvertisementCreateUiTest برای
        // $meta_json).
        $source = file_get_contents(app_path('Http/Livewire/TravelerVerifications/Create.php'));

        $this->assertStringNotContainsString('$airline', $source);
        $this->assertStringNotContainsString('$upload', $source);
        $this->assertStringNotContainsString('$payment', $source);
    }

    // -----------------------------------------------------------------
    // معماری — بدون تکرار قانون کسب‌وکار در لایه UI
    // -----------------------------------------------------------------

    public function test_create_component_does_not_construct_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/TravelerVerifications/Create.php'));

        $this->assertStringNotContainsString('TravelerVerification::create(', $source);
        $this->assertStringNotContainsString('new TravelerVerification(', $source);
        $this->assertStringContainsString('$travelerVerificationService->register(', $source);
    }
}
