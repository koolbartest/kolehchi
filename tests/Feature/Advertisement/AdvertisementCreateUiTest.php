<?php

namespace Tests\Feature\Advertisement;

use App\Http\Livewire\Advertisements\Create;
use App\Models\Advertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Nnjeim\World\Models\City as WorldCity;
use Nnjeim\World\Models\Country as WorldCountry;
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
        $this->seedWorldFixtureData();
    }

    /**
     * دادهٔ حداقلی World (nnjeim/world) — RefreshDatabase برای هر تست یک
     * دیتابیس تازه/خالی می‌سازد (فقط Migration ها اجرا می‌شوند، نه
     * Seeder واقعی World که فقط یک‌بار روی دیتابیس توسعهٔ محلی اجرا شده
     * است)، پس این تست‌ها فقط به همان دو کشور/شهر واقعی که سناریوهای
     * مسافر استفاده می‌کنند نیاز دارند — نه کل دیتاست ۱۵۰هزار شهری (که
     * Seed کردنش در هر تست بسیار کند می‌شد).
     */
    private function seedWorldFixtureData(): void
    {
        $canada = WorldCountry::create([
            'iso2' => 'CA',
            'name' => 'Canada',
            'status' => 1,
            'phone_code' => '1',
            'iso3' => 'CAN',
            'region' => 'Americas',
            'subregion' => 'Northern America',
        ]);

        $iran = WorldCountry::create([
            'iso2' => 'IR',
            'name' => 'Iran',
            'status' => 1,
            'phone_code' => '98',
            'iso3' => 'IRN',
            'region' => 'Asia',
            'subregion' => 'Southern Asia',
        ]);

        WorldCity::create([
            'country_id' => $canada->id,
            'state_id' => 0,
            'name' => 'Vancouver',
            'country_code' => 'CA',
        ]);

        WorldCity::create([
            'country_id' => $iran->id,
            'state_id' => 0,
            'name' => 'Tehran',
            'country_code' => 'IR',
        ]);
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

    /**
     * فرم فشردهٔ مسافر — بدون title/price/currency (رجوع به Create::save()).
     * origin/destination از دیتاست محلی nnjeim/world واقعاً موجودند
     * (تأییدشده مستقیم روی دیتابیس محلی، نه فرضی).
     */
    private function travelerFields(): array
    {
        return [
            'type' => Advertisement::TYPE_TRAVELER,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'travel_date' => now()->addDays(10)->toDateString(),
            'airline' => 'Test Airline',
            'description' => 'Test description',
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
            $this->travelerFields()
        );

        $component->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('type', Advertisement::TYPE_TRAVELER)->latest('id')->firstOrFail();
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

        foreach ($this->travelerFields() as $property => $value) {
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

        $advertisement = Advertisement::where('type', Advertisement::TYPE_TRAVELER)->latest('id')->firstOrFail();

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

    // -----------------------------------------------------------------
    // فرم فشردهٔ مسافر — بدون title/price/currency در UI
    // -----------------------------------------------------------------

    public function test_traveler_form_does_not_render_a_title_input(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_TRAVELER);

        $component->assertDontSee('id="ad-create-title"', false);
    }

    public function test_traveler_form_does_not_render_price_or_currency_inputs(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_TRAVELER);

        $component->assertDontSee('id="ad-create-price"', false);
        $component->assertDontSee('id="ad-create-currency"', false);
    }

    public function test_cargo_form_still_renders_title_price_and_currency_inputs(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_CARGO);

        $component->assertSee('id="ad-create-title"', false);
        $component->assertSee('id="ad-create-price"', false);
        $component->assertSee('id="ad-create-currency"', false);
    }

    // -----------------------------------------------------------------
    // Dropdown وابسته کشور→شهر (دیتاست محلی nnjeim/world)
    // -----------------------------------------------------------------

    public function test_selecting_a_country_exposes_only_cities_belonging_to_that_country(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('origin_country', 'CA');

        $component->assertSee('Vancouver');
        $component->assertDontSee('Tehran');

        $component->set('origin_country', 'IR');

        $component->assertSee('Tehran');
        $component->assertDontSee('Vancouver');
    }

    public function test_changing_origin_country_clears_previously_selected_incompatible_city(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('origin_country', 'CA')
            ->set('origin_city', 'Vancouver');

        $component->assertSet('origin_city', 'Vancouver');

        $component->set('origin_country', 'IR');

        $component->assertSet('origin_city', '');
    }

    public function test_changing_destination_country_clears_previously_selected_incompatible_city(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('destination_country', 'IR')
            ->set('destination_city', 'Tehran');

        $component->assertSet('destination_city', 'Tehran');

        $component->set('destination_country', 'CA');

        $component->assertSet('destination_city', '');
    }

    public function test_forged_city_country_combination_is_rejected_server_side(): void
    {
        $user = $this->makeUser();

        $fields = $this->travelerFields();
        // Tehran واقعاً در دیتاست موجود است اما متعلق به کانادا نیست — یک
        // ترکیب جعلی که فقط با دستکاری مستقیم Property (نه از طریق UI
        // واقعی) قابل ارسال است.
        $fields['origin_country'] = 'CA';
        $fields['origin_city'] = 'Tehran';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['origin_city']);
    }

    public function test_unknown_country_code_is_rejected_server_side(): void
    {
        $user = $this->makeUser();

        $fields = $this->travelerFields();
        $fields['origin_country'] = 'ZZ';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['origin_country']);
    }

    // -----------------------------------------------------------------
    // Airline
    // -----------------------------------------------------------------

    public function test_airline_is_stored_for_traveler_advertisement(): void
    {
        $user = $this->makeUser();

        $fields = $this->travelerFields();
        $fields['airline'] = 'Air Canada';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('type', Advertisement::TYPE_TRAVELER)->latest('id')->firstOrFail();
        $this->assertSame('Air Canada', $advertisement->airline);
    }

    // -----------------------------------------------------------------
    // عنوان خودکار — کاربر مسافر هرگز عنوان وارد نمی‌کند
    // -----------------------------------------------------------------

    public function test_traveler_title_is_generated_automatically_from_trip_data(): void
    {
        $user = $this->makeUser();

        $fields = $this->travelerFields();
        $fields['travel_date'] = '2026-09-03';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('type', Advertisement::TYPE_TRAVELER)->latest('id')->firstOrFail();
        $this->assertSame('Vancouver → Tehran | 2026-09-03', $advertisement->title);
    }

    public function test_traveler_title_property_supplied_by_client_is_overwritten_server_side(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class);

        foreach ($this->travelerFields() as $property => $value) {
            $component->set($property, $value);
        }

        // 'title' هیچ Input UI ای در حالت مسافر ندارد؛ حتی اگر کسی مستقیماً
        // Property را دستکاری کند، save() پیش از validate() آن را با
        // مقدار سرور-محور بازنویسی می‌کند.
        $component->set('title', 'Forged Title From Client');

        $component->call('save')->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('type', Advertisement::TYPE_TRAVELER)->latest('id')->firstOrFail();
        $this->assertNotSame('Forged Title From Client', $advertisement->title);
        $this->assertStringContainsString('Vancouver', $advertisement->title);
    }
}
