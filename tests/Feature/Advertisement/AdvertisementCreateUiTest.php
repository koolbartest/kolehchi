<?php

namespace Tests\Feature\Advertisement;

use App\Http\Livewire\Advertisements\Create;
use App\Models\Advertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 7 — پوشش فرم وب ثبت آگهی. این Component هیچ منطق
 * Status/مالکیت/مجوزدهی خودش ندارد (رجوع به docblock Create) — این تست
 * تمرکزش روی سیم‌کشی UI و مرزهای امنیتی است، نه تکرار پوشش کامل
 * AdvertisementServiceTest (Slice 2).
 */
class AdvertisementCreateUiTest extends TestCase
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

    private function baseFields(string $type): array
    {
        return [
            'type' => $type,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'travel_date' => now()->addDays(10)->toDateString(),
            'title' => 'Test advertisement',
            'description' => 'Test description',
            'price' => '50',
            'currency' => 'CAD',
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
        $this->get('/advertisements/create')->assertRedirect('/login');
    }

    public function test_unverified_user_is_redirected_to_verification_notice(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/advertisements/create')->assertRedirect(route('verification.notice'));
    }

    public function test_suspended_user_cannot_access_the_page(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/advertisements/create')->assertForbidden();
    }

    public function test_banned_user_cannot_access_the_page(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/advertisements/create')->assertForbidden();
    }

    public function test_verified_active_user_can_open_the_page(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/advertisements/create');

        $response->assertOk();
        $response->assertSee('dir="rtl"', false);
        $response->assertSeeText(__('advertisements.create_title'));
    }

    // -----------------------------------------------------------------
    // ثبت موفق هر سه نوع
    // -----------------------------------------------------------------

    public function test_successful_traveler_creation_results_in_pending_review(): void
    {
        $user = $this->makeUser();

        $component = $this->fillAndSave(
            Livewire::actingAs($user)->test(Create::class),
            $this->baseFields(Advertisement::TYPE_TRAVELER)
        );

        $component->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('title', 'Test advertisement')->firstOrFail();
        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->status);
        $this->assertNull($advertisement->published_at);
    }

    public function test_successful_cargo_creation_publishes_immediately(): void
    {
        $user = $this->makeUser();

        $component = $this->fillAndSave(
            Livewire::actingAs($user)->test(Create::class),
            $this->baseFields(Advertisement::TYPE_CARGO)
        );

        $component->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('title', 'Test advertisement')->firstOrFail();
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);
        $this->assertNotNull($advertisement->published_at);
    }

    public function test_successful_companion_creation_publishes_immediately(): void
    {
        $user = $this->makeUser();

        $component = $this->fillAndSave(
            Livewire::actingAs($user)->test(Create::class),
            $this->baseFields(Advertisement::TYPE_COMPANION)
        );

        $component->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('title', 'Test advertisement')->firstOrFail();
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);
        $this->assertNotNull($advertisement->published_at);
    }

    // -----------------------------------------------------------------
    // مالکیت / Redirect
    // -----------------------------------------------------------------

    public function test_newly_created_advertisement_belongs_to_the_authenticated_user(): void
    {
        $user = $this->makeUser();

        $this->fillAndSave(
            Livewire::actingAs($user)->test(Create::class),
            $this->baseFields(Advertisement::TYPE_CARGO)
        );

        $advertisement = Advertisement::where('title', 'Test advertisement')->firstOrFail();
        $this->assertSame($user->id, $advertisement->user_id);
    }

    public function test_redirects_to_my_advertisements_after_successful_creation(): void
    {
        $user = $this->makeUser();

        $component = $this->fillAndSave(
            Livewire::actingAs($user)->test(Create::class),
            $this->baseFields(Advertisement::TYPE_CARGO)
        );

        $component->assertRedirect(route('advertisements.mine'));
    }

    // -----------------------------------------------------------------
    // اعتبارسنجی
    // -----------------------------------------------------------------

    public function test_validation_requires_title(): void
    {
        $user = $this->makeUser();

        $fields = $this->baseFields(Advertisement::TYPE_CARGO);
        unset($fields['title']);

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['title' => 'required']);
    }

    public function test_validation_requires_a_valid_type(): void
    {
        $user = $this->makeUser();

        $fields = $this->baseFields(Advertisement::TYPE_CARGO);
        $fields['type'] = 'not_a_real_type';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['type']);
    }

    public function test_validation_requires_type_to_be_selected(): void
    {
        $user = $this->makeUser();

        $fields = $this->baseFields(Advertisement::TYPE_CARGO);
        $fields['type'] = '';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['type' => 'required']);
    }

    // -----------------------------------------------------------------
    // چندکشوری
    // -----------------------------------------------------------------

    public function test_supports_canada_to_iran_route(): void
    {
        $user = $this->makeUser();

        $fields = $this->baseFields(Advertisement::TYPE_CARGO);
        $fields['origin_country'] = 'CA';
        $fields['origin_city'] = 'Vancouver';
        $fields['destination_country'] = 'IR';
        $fields['destination_city'] = 'Tehran';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('title', 'Test advertisement')->firstOrFail();
        $this->assertSame('CA', $advertisement->origin_country);
        $this->assertSame('Vancouver', $advertisement->origin_city);
        $this->assertSame('IR', $advertisement->destination_country);
        $this->assertSame('Tehran', $advertisement->destination_city);
    }

    public function test_supports_australia_to_australia_route_with_no_canada_only_assumption(): void
    {
        $user = $this->makeUser();

        $fields = $this->baseFields(Advertisement::TYPE_CARGO);
        $fields['origin_country'] = 'AU';
        $fields['origin_city'] = 'Sydney';
        $fields['destination_country'] = 'AU';
        $fields['destination_city'] = 'Melbourne';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('title', 'Test advertisement')->firstOrFail();
        $this->assertSame('AU', $advertisement->origin_country);
        $this->assertSame('Sydney', $advertisement->origin_city);
        $this->assertSame('AU', $advertisement->destination_country);
        $this->assertSame('Melbourne', $advertisement->destination_city);
    }

    // -----------------------------------------------------------------
    // محافظت در برابر دستکاری
    // -----------------------------------------------------------------

    public function test_manipulated_user_id_and_status_properties_have_no_effect_on_the_created_advertisement(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class);

        foreach ($this->baseFields(Advertisement::TYPE_TRAVELER) as $property => $value) {
            $component->set($property, $value);
        }

        // Component ندارد Property عمومی user_id یا status — این تلاش صرفاً
        // یک Property پویا/بی‌اثر می‌سازد که save() هرگز از آن نمی‌خواند
        // (رجوع به docblock Create). اگر Livewire خودش این تلاش را با
        // Exception رد کند، آن رفتار هم برای این تست معتبر است.
        try {
            $component->set('user_id', $other->id);
            $component->set('status', Advertisement::STATUS_PUBLISHED);
        } catch (\Throwable) {
            // انتظار می‌رود: Livewire ممکن است این Property های ناموجود را رد کند.
        }

        $component->call('save')->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('title', 'Test advertisement')->firstOrFail();

        $this->assertSame($user->id, $advertisement->user_id);
        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->status);
    }

    // -----------------------------------------------------------------
    // محافظت در برابر ارسال تکراری
    // -----------------------------------------------------------------

    public function test_submit_button_has_duplicate_submission_protection(): void
    {
        $user = $this->makeUser();

        $response = $this->actingAs($user)->get('/advertisements/create');

        $response->assertOk();
        $response->assertSee('wire:loading.attr="disabled"', false);
        $response->assertSee('wire:target="save"', false);
    }

    // -----------------------------------------------------------------
    // معماری — بدون تکرار قانون کسب‌وکار در لایه UI
    // -----------------------------------------------------------------

    public function test_create_component_does_not_construct_advertisement_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Advertisements/Create.php'));

        $this->assertStringNotContainsString('Advertisement::create(', $source);
        $this->assertStringNotContainsString('new Advertisement(', $source);
        $this->assertStringContainsString('$advertisementService->create(', $source);
    }

    public function test_create_component_has_no_meta_json_property(): void
    {
        // جست‌وجوی نماد واقعی PHP ($meta_json)، نه صرفاً کلمه — چون Docblock
        // این کلاس عمداً و به‌درستی دلیل نبود meta_json را در نثر توضیح
        // می‌دهد؛ آنچه این تست واقعاً باید رد کند یک Property/متغیر واقعی
        // است، نه توضیح مستندسازی.
        $source = file_get_contents(app_path('Http/Livewire/Advertisements/Create.php'));

        $this->assertStringNotContainsString('$meta_json', $source);
    }
}
