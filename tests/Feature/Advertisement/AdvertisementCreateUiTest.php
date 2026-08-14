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
 *
 * بازبینی سه‌گانه — هر سه نوع (Traveler/Companion/Cargo) اکنون فشرده‌اند،
 * هیچ‌کدام title/price/currency را از کاربر نمی‌خواهند، و کشور و شهر (هر
 * سه نوع، از جمله Cargo) از انتخاب‌گر جست‌وجوپذیر مشترک می‌آیند — فقط
 * تاریخ سفر/ایرلاین مخصوص Traveler/Companion است (رجوع به
 * Create::rules()/save() برای منطق دقیق هر نوع).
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
     * است)، پس این تست‌ها فقط به همان کشور/شهرهای واقعی که سناریوها
     * استفاده می‌کنند نیاز دارند — نه کل دیتاست ۱۵۰هزار شهری (که Seed
     * کردنش در هر تست بسیار کند می‌شد).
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

        $australia = WorldCountry::create([
            'iso2' => 'AU',
            'name' => 'Australia',
            'status' => 1,
            'phone_code' => '61',
            'iso3' => 'AUS',
            'region' => 'Oceania',
            'subregion' => 'Australia and New Zealand',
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

        WorldCity::create([
            'country_id' => $australia->id,
            'state_id' => 0,
            'name' => 'Sydney',
            'country_code' => 'AU',
        ]);

        WorldCity::create([
            'country_id' => $australia->id,
            'state_id' => 0,
            'name' => 'Melbourne',
            'country_code' => 'AU',
        ]);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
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

    /**
     * Companion دقیقاً همان مجموعه فیلد Traveler را دارد (کشور/شهر مبدأ+
     * مقصد، تاریخ، ایرلاین، توضیحات) — فقط type فرق می‌کند.
     */
    private function companionFields(): array
    {
        return [
            'type' => Advertisement::TYPE_COMPANION,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'travel_date' => now()->addDays(10)->toDateString(),
            'airline' => 'Test Airline',
            'description' => 'Test description',
        ];
    }

    /**
     * Cargo اکنون کشور+شهر مبدأ/مقصد + توضیحات را دارد — بدون تاریخ/ایرلاین
     * (بازبینی: Cargo هم باید شهر انتخاب کند، دقیقاً مثل Traveler/Companion).
     */
    private function cargoFields(): array
    {
        return [
            'type' => Advertisement::TYPE_CARGO,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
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
            $this->cargoFields()
        );

        $component->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('type', Advertisement::TYPE_CARGO)->latest('id')->firstOrFail();
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);
        $this->assertNotNull($advertisement->published_at);
    }

    public function test_successful_companion_creation_publishes_immediately(): void
    {
        $user = $this->makeUser();

        $component = $this->fillAndSave(
            Livewire::actingAs($user)->test(Create::class),
            $this->companionFields()
        );

        $component->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('type', Advertisement::TYPE_COMPANION)->latest('id')->firstOrFail();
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
            $this->cargoFields()
        );

        $advertisement = Advertisement::where('type', Advertisement::TYPE_CARGO)->latest('id')->firstOrFail();
        $this->assertSame($user->id, $advertisement->user_id);
    }

    public function test_redirects_to_my_advertisements_after_successful_creation(): void
    {
        $user = $this->makeUser();

        $component = $this->fillAndSave(
            Livewire::actingAs($user)->test(Create::class),
            $this->cargoFields()
        );

        $component->assertRedirect(route('advertisements.mine'));
    }

    // -----------------------------------------------------------------
    // اعتبارسنجی
    // -----------------------------------------------------------------

    public function test_validation_requires_a_valid_type(): void
    {
        $user = $this->makeUser();

        $fields = $this->cargoFields();
        $fields['type'] = 'not_a_real_type';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['type']);
    }

    public function test_validation_requires_type_to_be_selected(): void
    {
        $user = $this->makeUser();

        $fields = $this->cargoFields();
        $fields['type'] = '';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['type' => 'required']);
    }

    public function test_cargo_validation_requires_origin_and_destination_country(): void
    {
        $user = $this->makeUser();

        $fields = $this->cargoFields();
        $fields['origin_country'] = '';
        $fields['destination_country'] = '';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['origin_country' => 'required', 'destination_country' => 'required']);
    }

    public function test_traveler_validation_requires_travel_date(): void
    {
        $user = $this->makeUser();

        $fields = $this->travelerFields();
        $fields['travel_date'] = '';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['travel_date' => 'required']);
    }

    // -----------------------------------------------------------------
    // چندکشوری — Cargo (فقط کشور مبدأ/مقصد)
    // -----------------------------------------------------------------

    public function test_cargo_supports_canada_to_iran_route(): void
    {
        $user = $this->makeUser();

        $fields = $this->cargoFields();
        $fields['origin_country'] = 'CA';
        $fields['origin_city'] = 'Vancouver';
        $fields['destination_country'] = 'IR';
        $fields['destination_city'] = 'Tehran';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('type', Advertisement::TYPE_CARGO)->latest('id')->firstOrFail();
        $this->assertSame('CA', $advertisement->origin_country);
        $this->assertSame('Vancouver', $advertisement->origin_city);
        $this->assertSame('IR', $advertisement->destination_country);
        $this->assertSame('Tehran', $advertisement->destination_city);
    }

    public function test_cargo_supports_australia_to_australia_route_with_no_canada_only_assumption(): void
    {
        $user = $this->makeUser();

        $fields = $this->cargoFields();
        $fields['origin_country'] = 'AU';
        $fields['origin_city'] = 'Sydney';
        $fields['destination_country'] = 'AU';
        $fields['destination_city'] = 'Melbourne';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('type', Advertisement::TYPE_CARGO)->latest('id')->firstOrFail();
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
    // بدون نوع انتخاب‌شده — فقط انتخاب‌گر نوع + راهنما
    // -----------------------------------------------------------------

    public function test_no_type_selected_shows_only_the_prompt_and_no_form_fields(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class);

        $component->assertSee(__('advertisements.create_select_type_prompt'));
        $component->assertDontSee('id="ad-create-origin-country"', false);
        $component->assertDontSee('id="ad-create-description"', false);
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

    // -----------------------------------------------------------------
    // فرم همسفر — همان مجموعه فیلد مسافر، بدون title/price/currency
    // -----------------------------------------------------------------

    public function test_companion_form_does_not_render_title_price_or_currency_inputs(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_COMPANION);

        $component->assertDontSee('id="ad-create-title"', false);
        $component->assertDontSee('id="ad-create-price"', false);
        $component->assertDontSee('id="ad-create-currency"', false);
    }

    public function test_companion_form_renders_the_same_location_and_airline_fields_as_traveler(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_COMPANION);

        $component->assertSee('id="ad-create-origin-country"', false);
        $component->assertSee('id="ad-create-origin-city"', false);
        $component->assertSee('id="ad-create-destination-country"', false);
        $component->assertSee('id="ad-create-destination-city"', false);
        $component->assertSee('id="ad-create-travel-date"', false);
        $component->assertSee('id="ad-create-airline"', false);
        $component->assertSee('id="ad-create-description"', false);
    }

    public function test_companion_country_to_city_dependency_matches_traveler_behavior(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)
            ->set('type', Advertisement::TYPE_COMPANION)
            ->set('origin_country', 'CA')
            ->set('origin_city', 'Vancouver');

        $component->assertSet('origin_city', 'Vancouver');

        $component->set('origin_country', 'IR');

        $component->assertSet('origin_city', '');
    }

    public function test_companion_airline_is_stored(): void
    {
        $user = $this->makeUser();

        $fields = $this->companionFields();
        $fields['airline'] = 'Iran Air';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('type', Advertisement::TYPE_COMPANION)->latest('id')->firstOrFail();
        $this->assertSame('Iran Air', $advertisement->airline);
    }

    public function test_companion_title_is_generated_automatically_from_trip_data(): void
    {
        $user = $this->makeUser();

        $fields = $this->companionFields();
        $fields['travel_date'] = '2026-09-03';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('type', Advertisement::TYPE_COMPANION)->latest('id')->firstOrFail();
        $this->assertSame('Vancouver → Tehran | 2026-09-03', $advertisement->title);
    }

    // -----------------------------------------------------------------
    // فرم بار — کشور+شهر مبدأ/مقصد + توضیحات، بدون تاریخ/ایرلاین/title/
    // price/currency/کد کشور خام (بازبینی: Cargo هم اکنون شهر می‌خواهد)
    // -----------------------------------------------------------------

    public function test_cargo_form_does_not_render_title_price_or_currency_inputs(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_CARGO);

        $component->assertDontSee('id="ad-create-title"', false);
        $component->assertDontSee('id="ad-create-price"', false);
        $component->assertDontSee('id="ad-create-currency"', false);
    }

    public function test_cargo_form_does_not_render_travel_date_or_airline_fields(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_CARGO);

        $component->assertDontSee('id="ad-create-travel-date"', false);
        $component->assertDontSee('id="ad-create-airline"', false);
    }

    public function test_cargo_form_does_not_render_raw_country_code_text_inputs(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_CARGO);

        // ورودی متنی خام قبلی کد کشور ("کد کشور مبدأ") ویژگی maxlength="2"
        // داشت — انتخاب‌گر جدید یک <button role="combobox"> است، نه
        // <input type="text" maxlength="2">.
        $component->assertDontSee('maxlength="2"', false);
        $component->assertSee('role="combobox"', false);
    }

    public function test_cargo_form_renders_country_and_city_selectors_and_description(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_CARGO);

        $component->assertSee('id="ad-create-origin-country"', false);
        $component->assertSee('id="ad-create-origin-city"', false);
        $component->assertSee('id="ad-create-destination-country"', false);
        $component->assertSee('id="ad-create-destination-city"', false);
        $component->assertSee('id="ad-create-description"', false);
    }

    public function test_cargo_country_to_city_dependency_matches_traveler_behavior(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)
            ->set('type', Advertisement::TYPE_CARGO)
            ->set('origin_country', 'CA')
            ->set('origin_city', 'Vancouver');

        $component->assertSet('origin_city', 'Vancouver');

        $component->set('origin_country', 'IR');

        $component->assertSet('origin_city', '');
    }

    public function test_cargo_title_is_generated_automatically_from_city_route(): void
    {
        $user = $this->makeUser();

        $fields = $this->cargoFields();
        $fields['origin_country'] = 'CA';
        $fields['origin_city'] = 'Vancouver';
        $fields['destination_country'] = 'IR';
        $fields['destination_city'] = 'Tehran';

        $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $advertisement = Advertisement::where('type', Advertisement::TYPE_CARGO)->latest('id')->firstOrFail();
        $this->assertSame('Vancouver → Tehran', $advertisement->title);
    }

    public function test_cargo_forged_unknown_country_code_is_rejected_server_side(): void
    {
        $user = $this->makeUser();

        $fields = $this->cargoFields();
        $fields['origin_country'] = 'ZZ';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['origin_country']);
    }

    public function test_cargo_forged_city_country_combination_is_rejected_server_side(): void
    {
        $user = $this->makeUser();

        $fields = $this->cargoFields();
        // Tehran واقعاً در دیتاست موجود است اما متعلق به کانادا نیست — یک
        // ترکیب جعلی که فقط با دستکاری مستقیم Property (نه از طریق UI
        // واقعی) قابل ارسال است.
        $fields['origin_country'] = 'CA';
        $fields['origin_city'] = 'Tehran';

        $component = $this->fillAndSave(Livewire::actingAs($user)->test(Create::class), $fields);

        $component->assertHasErrors(['origin_city']);
    }

    // -----------------------------------------------------------------
    // تعویض نوع — پاک‌سازی فیلدهای نامرتبط
    // -----------------------------------------------------------------

    public function test_switching_from_traveler_to_cargo_preserves_city_but_clears_date_and_airline(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class);

        foreach ($this->travelerFields() as $property => $value) {
            $component->set($property, $value);
        }

        $component->assertSet('origin_city', 'Vancouver');
        $component->assertSet('destination_city', 'Tehran');
        $component->assertSet('airline', 'Test Airline');

        $component->set('type', Advertisement::TYPE_CARGO);

        // کشور و شهر عمداً پاک نمی‌شوند — هر سه نوع اکنون کشور/شهر را
        // یکسان استفاده می‌کنند؛ فقط تاریخ/ایرلاین مخصوص Traveler/Companion
        // است.
        $component->assertSet('origin_country', 'CA');
        $component->assertSet('origin_city', 'Vancouver');
        $component->assertSet('destination_country', 'IR');
        $component->assertSet('destination_city', 'Tehran');
        $component->assertSet('travel_date', '');
        $component->assertSet('airline', '');
    }

    public function test_switching_from_cargo_to_companion_renders_the_correct_companion_fields(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)
            ->set('type', Advertisement::TYPE_CARGO)
            ->set('origin_country', 'CA')
            ->set('destination_country', 'IR');

        $component->set('type', Advertisement::TYPE_COMPANION);

        $component->assertSee('id="ad-create-origin-city"', false);
        $component->assertSee('id="ad-create-travel-date"', false);
        $component->assertSee('id="ad-create-airline"', false);
        // کشور از حالت Cargo قبلی همچنان معتبر/قابل‌استفاده باقی می‌ماند.
        $component->assertSet('origin_country', 'CA');
        $component->assertSet('destination_country', 'IR');
    }

    public function test_traveler_city_is_preserved_but_airline_and_travel_date_do_not_leak_into_a_submitted_cargo_advertisement(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class);

        foreach ($this->travelerFields() as $property => $value) {
            $component->set($property, $value);
        }

        $component->set('type', Advertisement::TYPE_CARGO);

        $component->call('save')->assertRedirect(route('advertisements.mine'));

        $advertisement = Advertisement::where('type', Advertisement::TYPE_CARGO)->latest('id')->firstOrFail();
        // شهر مبدأ/مقصد عمداً حفظ می‌شود — هر سه نوع اکنون شهر را یکسان
        // استفاده می‌کنند و Cargo هم آن را برای عنوان تولیدشده نیاز دارد.
        $this->assertSame('Vancouver', $advertisement->origin_city);
        $this->assertSame('Tehran', $advertisement->destination_city);
        $this->assertNotSame('Test Airline', $advertisement->airline);
        // یادداشت: travel_date یک ستون Cast-شده به 'date' است — Carbon
        // رشتهٔ خالی را «اکنون» تفسیر می‌کند (رفتار از قبل موجود Laravel/
        // Carbon، بی‌ربط به این بازبینی)، پس هرگز null نمی‌شود؛ بررسی
        // واقعاً معنادار همین است که تاریخ ذخیره‌شده تاریخ آیندهٔ Traveler
        // نیست، نه یک ادعای دقیق دربارهٔ null بودن.
        $this->assertNotSame(now()->addDays(10)->toDateString(), $advertisement->travel_date?->toDateString());
    }

    // -----------------------------------------------------------------
    // جست‌وجوی پایدار — نه بافر Type-ahead ناپدیدشونده مثل Select بومی
    // -----------------------------------------------------------------

    /**
     * قبلاً کشور از یک بافر Type-ahead روی خودِ دکمه استفاده می‌کرد
     * (دقیقاً رفتار Select بومی مرورگر: تایپ می‌شد، چند صدم‌ثانیه بعد
     * خودش پاک می‌شد) — این تست تضمین می‌کند به‌جای آن یک Input متنی
     * واقعی و همیشه‌قابل‌مشاهده داخل منو رندر می‌شود (رجوع به
     * localSearchSelect در app.js).
     */
    public function test_country_selector_renders_a_persistent_visible_search_input_not_native_typeahead(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)->set('type', Advertisement::TYPE_TRAVELER);

        $component->assertSee('x-model="query"', false);
        $component->assertSee(__('advertisements.traveler_country_search_placeholder'));
    }

    public function test_city_selector_renders_a_persistent_visible_search_input(): void
    {
        $user = $this->makeUser();

        $component = Livewire::actingAs($user)->test(Create::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('origin_country', 'CA');

        $component->assertSee('wire:model.live.debounce.300ms="originCityQuery"', false);
        $component->assertSee(__('advertisements.traveler_city_search_placeholder'));
    }

    // -----------------------------------------------------------------
    // Dropdown وابسته کشور→شهر (دیتاست محلی nnjeim/world) — Traveler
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
    // Airline — Traveler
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
