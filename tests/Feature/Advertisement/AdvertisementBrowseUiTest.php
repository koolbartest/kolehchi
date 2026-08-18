<?php

namespace Tests\Feature\Advertisement;

use App\Http\Livewire\Advertisements\Browse;
use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 2 Slice 5 — پوشش صفحه عمومی فهرست آگهی‌ها. این Component هیچ منطق
 * فیلتر/دیدپذیری خودش ندارد (رجوع به docblock Browse) — این تست تمرکزش
 * روی سیم‌کشی UI (دسترسی مهمان، رندر فیلترها، Pagination، عدم افشای فیلد
 * خصوصی) است، نه تکرار پوشش کامل AdvertisementQueryServiceTest (Slice 3).
 *
 * بازبینی فیلترهای ساختاریافته — کارت‌های عمومی دیگر title را نمایش
 * نمی‌دهند (رجوع به docblock browse.blade.php)، پس همهٔ تست‌ها آگهی‌ها را
 * از طریق فیلدهای ساختاریافتهٔ واقعاً نمایش‌داده‌شده (origin_city/
 * destination_city/description) از هم تشخیص می‌دهند، نه عنوان.
 *
 * بازبینی Draft/Applied (این مرحله) — رجوع کامل به docblock Browse::search().
 * هر تستی که واقعاً نتایج را فیلتر می‌کند باید صریحاً ->call('search') را
 * بعد از ->set(...) بزند؛ تست‌هایی که فقط رفتار فوری فرم (کشور→شهر،
 * نوع→نمایش تاریخ) را بررسی می‌کنند نیازی به آن ندارند.
 */
class AdvertisementBrowseUiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ad-browse-search-btn = زرد («Draft همین الان دقیقاً با Applied
     * یکسان است» — نتایج فعلی واقعاً همین فیلترها را نشان می‌دهند).
     * ad-browse-search-btn-idle = تیره («Dirty» — فیلتری تغییر کرده اما
     * هنوز «جستجو» زده نشده). رجوع کامل به $isSearchApplied در
     * browse.blade.php.
     */
    private const SEARCH_APPLIED_MARKER = 'class="ad-browse-search-btn w-full';

    private const SEARCH_DIRTY_MARKER = 'class="ad-browse-search-btn-idle w-full';

    public function test_guest_can_view_browse_page(): void
    {
        $response = $this->get('/advertisements');

        $response->assertOk();
        $response->assertSeeText('آگهی‌ها');
    }

    public function test_only_publicly_visible_advertisements_are_listed(): void
    {
        Advertisement::factory()->published()->create(['origin_city' => 'VisibleCity', 'expires_at' => null]);
        Advertisement::factory()->published()->create(['origin_city' => 'StaleCity', 'expires_at' => now()->subDay()]);
        Advertisement::factory()->create(['origin_city' => 'PendingCity', 'status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->create(['origin_city' => 'RejectedCity', 'status' => Advertisement::STATUS_REJECTED]);
        Advertisement::factory()->create(['origin_city' => 'SuspendedCity', 'status' => Advertisement::STATUS_SUSPENDED]);
        Advertisement::factory()->create(['origin_city' => 'ArchivedCity', 'status' => Advertisement::STATUS_ARCHIVED]);

        Livewire::test(Browse::class)
            ->assertSee('VisibleCity')
            ->assertDontSee('StaleCity')
            ->assertDontSee('PendingCity')
            ->assertDontSee('RejectedCity')
            ->assertDontSee('SuspendedCity')
            ->assertDontSee('ArchivedCity');
    }

    public function test_shows_no_results_message_when_nothing_matches(): void
    {
        Livewire::test(Browse::class)
            ->assertSee(__('advertisements.no_results'));
    }

    // -----------------------------------------------------------------
    // رندر عناصر UI جدید — دکمهٔ جستجو، ریست، سلکتور تفکیک‌شدهٔ نوع.
    // -----------------------------------------------------------------

    public function test_search_button_renders(): void
    {
        Livewire::test(Browse::class)
            ->assertSee(__('advertisements.search_submit'));
    }

    public function test_reset_control_renders(): void
    {
        Livewire::test(Browse::class)
            ->assertSee(__('advertisements.filter_reset'));
    }

    public function test_segmented_type_selector_renders_all_options(): void
    {
        Livewire::test(Browse::class)
            ->assertSee(__('advertisements.filter_type_all'))
            ->assertSee(__('advertisements.type_traveler'))
            ->assertSee(__('advertisements.type_cargo'))
            ->assertSee(__('advertisements.type_companion'));
    }

    public function test_no_free_text_keyword_field_exists(): void
    {
        Livewire::test(Browse::class)
            ->assertDontSee(__('advertisements.filter_keyword'));
    }

    // -----------------------------------------------------------------
    // Draft در برابر Applied — مهم‌ترین رفتار این بازبینی.
    // -----------------------------------------------------------------

    public function test_changing_draft_filters_without_search_does_not_change_results(): void
    {
        Advertisement::factory()->published()->cargo()->create(['origin_city' => 'DraftUnaffectedCity']);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->set('originCity', 'SomeOtherCity')
            ->set('destinationCountry', 'IR')
            ->set('destinationCity', 'Tehran')
            ->assertSee('DraftUnaffectedCity');
    }

    public function test_search_applies_traveler_cargo_and_companion_type(): void
    {
        Advertisement::factory()->published()->cargo()->create(['origin_city' => 'CargoTypeCity']);
        Advertisement::factory()->published()->traveler()->create(['origin_city' => 'TravelerTypeCity']);
        Advertisement::factory()->published()->companion()->create(['origin_city' => 'CompanionTypeCity']);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->call('search')
            ->assertSee('TravelerTypeCity')
            ->assertDontSee('CargoTypeCity')
            ->assertDontSee('CompanionTypeCity');

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_CARGO)
            ->call('search')
            ->assertSee('CargoTypeCity')
            ->assertDontSee('TravelerTypeCity')
            ->assertDontSee('CompanionTypeCity');

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_COMPANION)
            ->call('search')
            ->assertSee('CompanionTypeCity')
            ->assertDontSee('CargoTypeCity')
            ->assertDontSee('TravelerTypeCity');
    }

    public function test_search_applies_origin_and_destination_country_and_city(): void
    {
        Advertisement::factory()->published()->create([
            'origin_country' => 'CA', 'origin_city' => 'Vancouver',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);
        Advertisement::factory()->published()->create([
            'origin_country' => 'AU', 'origin_city' => 'Sydney',
            'destination_country' => 'FR', 'destination_city' => 'Paris',
        ]);

        Livewire::test(Browse::class)
            ->set('originCountry', 'CA')
            ->set('originCity', 'Vancouver')
            ->set('destinationCountry', 'IR')
            ->set('destinationCity', 'Tehran')
            ->call('search')
            ->assertSee('Vancouver')
            ->assertDontSee('Sydney');
    }

    public function test_search_applies_combined_type_origin_and_destination(): void
    {
        // هر سه آگهی دقیقاً همان کشور/شهر مبدأ+مقصد را دارند — فقط نوع
        // متفاوت است، تا واقعاً معلوم شود ترکیب فیلترها (نه فقط فیلتر شهر)
        // نتیجه را محدود می‌کند.
        Advertisement::factory()->published()->traveler()->create([
            'origin_country' => 'CA', 'origin_city' => 'CombinedCity',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
            'description' => 'Combined match description',
        ]);
        Advertisement::factory()->published()->cargo()->create([
            'origin_country' => 'CA', 'origin_city' => 'CombinedCity',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
            'description' => 'Combined wrong type description',
        ]);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->set('originCity', 'CombinedCity')
            ->set('destinationCountry', 'IR')
            ->set('destinationCity', 'Tehran')
            ->call('search')
            ->assertSee('Combined match description')
            ->assertDontSee('Combined wrong type description');
    }

    public function test_search_applies_traveler_travel_date_only_after_clicking_search(): void
    {
        Advertisement::factory()->published()->traveler()->create([
            'origin_city' => 'TravelerDateMatchCity', 'travel_date' => '2026-09-01',
        ]);
        Advertisement::factory()->published()->traveler()->create([
            'origin_city' => 'TravelerDateOtherCity', 'travel_date' => '2026-09-15',
        ]);

        $component = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('travelDate', '2026-09-01');

        // هنوز «جستجو» زده نشده — هر دو باید دیده شوند.
        $component->assertSee('TravelerDateMatchCity')->assertSee('TravelerDateOtherCity');

        $component->call('search')
            ->assertSee('TravelerDateMatchCity')
            ->assertDontSee('TravelerDateOtherCity');
    }

    public function test_search_applies_companion_travel_date_only_after_clicking_search(): void
    {
        Advertisement::factory()->published()->companion()->create([
            'origin_city' => 'CompanionDateMatchCity', 'travel_date' => '2026-09-01',
        ]);
        Advertisement::factory()->published()->companion()->create([
            'origin_city' => 'CompanionDateOtherCity', 'travel_date' => '2026-09-15',
        ]);

        $component = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_COMPANION)
            ->set('travelDate', '2026-09-01');

        $component->assertSee('CompanionDateMatchCity')->assertSee('CompanionDateOtherCity');

        $component->call('search')
            ->assertSee('CompanionDateMatchCity')
            ->assertDontSee('CompanionDateOtherCity');
    }

    // -----------------------------------------------------------------
    // نوع → نمایش/پاک‌شدن فوری تاریخ (روی Draft) — مستقل از «جستجو».
    // -----------------------------------------------------------------

    public function test_travel_date_field_is_hidden_unless_traveler_or_companion_selected(): void
    {
        Livewire::test(Browse::class)
            ->assertDontSee(__('advertisements.field_travel_date'))
            ->set('type', Advertisement::TYPE_CARGO)
            ->assertDontSee(__('advertisements.field_travel_date'))
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->assertSee(__('advertisements.field_travel_date'));
    }

    public function test_switching_away_from_traveler_or_companion_clears_draft_travel_date(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('travelDate', '2026-09-01')
            ->set('type', Advertisement::TYPE_CARGO)
            ->assertSet('travelDate', '');

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_COMPANION)
            ->set('travelDate', '2026-09-01')
            ->set('type', '')
            ->assertSet('travelDate', '');
    }

    public function test_switching_to_cargo_and_searching_clears_stale_applied_travel_date(): void
    {
        Advertisement::factory()->published()->cargo()->create(['origin_city' => 'StaleDateCargoCity']);

        $component = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('travelDate', '2026-09-01')
            ->call('search');

        // نوع Applied هنوز Traveler است — آگهی Cargo نباید دیده شود.
        $component->assertDontSee('StaleDateCargoCity');

        // تغییر Draft به Cargo فوراً travelDate را پاک می‌کند؛ «جستجوی» بعدی
        // نباید هیچ اثری از آن تاریخ قدیمی روی نتیجهٔ Cargo داشته باشد.
        $component
            ->set('type', Advertisement::TYPE_CARGO)
            ->call('search')
            ->assertSee('StaleDateCargoCity');
    }

    public function test_cargo_search_never_applies_a_travel_date_filter(): void
    {
        Advertisement::factory()->published()->cargo()->create(['origin_city' => 'CargoAnyDateCity']);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_CARGO)
            ->call('search')
            ->assertSee('CargoAnyDateCity');
    }

    // -----------------------------------------------------------------
    // کشور → شهر — همچنان فوری، مستقل از Draft/Applied.
    // -----------------------------------------------------------------

    public function test_selecting_new_origin_country_clears_previously_selected_origin_city(): void
    {
        Livewire::test(Browse::class)
            ->set('originCountry', 'CA')
            ->set('originCity', 'Vancouver')
            ->set('originCountry', 'AU')
            ->assertSet('originCity', '');
    }

    public function test_selecting_new_destination_country_clears_previously_selected_destination_city(): void
    {
        Livewire::test(Browse::class)
            ->set('destinationCountry', 'IR')
            ->set('destinationCity', 'Tehran')
            ->set('destinationCountry', 'FR')
            ->assertSet('destinationCity', '');
    }

    public function test_mismatched_city_country_combination_is_handled_safely(): void
    {
        Advertisement::factory()->published()->create(['origin_country' => 'CA', 'origin_city' => 'Vancouver']);

        // ترکیب کشور/شهر جعلی — Browse هرگز کشور/شهر را متقاطع Validate
        // نمی‌کند (فقط AND ساده روی دو ستون)، پس باید فقط به‌صورت امن هیچ
        // نتیجه‌ای برنگرداند، نه خطا بدهد.
        Livewire::test(Browse::class)
            ->set('originCountry', 'CA')
            ->set('originCity', 'NonexistentCityXYZ')
            ->call('search')
            ->assertSee(__('advertisements.no_results'));
    }

    // -----------------------------------------------------------------
    // Reset — مسیر/تاریخ (Draft+Applied) پاک می‌شود، اما «type» (Draft و
    // Applied هر دو) عمداً حفظ می‌شود — رجوع کامل به docblock
    // Browse::resetFilters().
    // -----------------------------------------------------------------

    public function test_reset_while_traveler_selected_preserves_traveler(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->call('resetFilters')
            ->assertSet('type', Advertisement::TYPE_TRAVELER)
            ->assertSet('appliedType', Advertisement::TYPE_TRAVELER);
    }

    public function test_reset_while_cargo_selected_preserves_cargo(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_CARGO)
            ->set('originCountry', 'CA')
            ->call('resetFilters')
            ->assertSet('type', Advertisement::TYPE_CARGO)
            ->assertSet('appliedType', Advertisement::TYPE_CARGO);
    }

    public function test_reset_while_companion_selected_preserves_companion(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_COMPANION)
            ->set('originCountry', 'CA')
            ->call('resetFilters')
            ->assertSet('type', Advertisement::TYPE_COMPANION)
            ->assertSet('appliedType', Advertisement::TYPE_COMPANION);
    }

    public function test_reset_while_all_selected_stays_on_all(): void
    {
        Livewire::test(Browse::class)
            ->set('originCountry', 'CA')
            ->call('resetFilters')
            ->assertSet('type', '')
            ->assertSet('appliedType', '');
    }

    public function test_reset_clears_draft_route_and_date_filters(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->set('originCity', 'Vancouver')
            ->set('destinationCountry', 'IR')
            ->set('destinationCity', 'Tehran')
            ->set('travelDate', '2026-09-01')
            ->call('resetFilters')
            ->assertSet('originCountry', '')
            ->assertSet('originCity', '')
            ->assertSet('destinationCountry', '')
            ->assertSet('destinationCity', '')
            ->assertSet('travelDate', '');
    }

    public function test_reset_clears_applied_route_and_date_filters(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->set('originCity', 'Vancouver')
            ->set('destinationCountry', 'IR')
            ->set('destinationCity', 'Tehran')
            ->set('travelDate', '2026-09-01')
            ->call('search')
            ->call('resetFilters')
            ->assertSet('appliedOriginCountry', '')
            ->assertSet('appliedOriginCity', '')
            ->assertSet('appliedDestinationCountry', '')
            ->assertSet('appliedDestinationCity', '')
            ->assertSet('appliedTravelDate', '');
    }

    public function test_reset_keeps_selected_type_as_the_applied_result_filter(): void
    {
        Advertisement::factory()->published()->traveler()->create([
            'description' => 'Traveler kept after reset',
        ]);
        Advertisement::factory()->published()->cargo()->create([
            'description' => 'Cargo excluded after reset',
        ]);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->set('originCity', 'Vancouver')
            ->call('search')
            ->call('resetFilters')
            ->assertSee('Traveler kept after reset')
            ->assertDontSee('Cargo excluded after reset');
    }

    public function test_reset_filters_resets_pagination(): void
    {
        for ($i = 1; $i <= 13; $i++) {
            Advertisement::factory()->published()->create([
                'origin_city' => "ResetPaginationCity{$i}",
                'published_at' => now()->subMinutes($i),
            ]);
        }

        Livewire::test(Browse::class)
            ->call('gotoPage', 2)
            ->assertSee('ResetPaginationCity13')
            ->call('resetFilters')
            ->assertSee('ResetPaginationCity1')
            ->assertDontSee('ResetPaginationCity13');
    }

    // -----------------------------------------------------------------
    // رنگ دکمهٔ «جستجو» — Browse::$hasSearched صریح («آیا از آخرین
    // بارگذاری/Reset حداقل یک‌بار روی «جستجو» کلیک شده») + تطابق Draft با
    // آخرین Applied. صرفِ Draft==Applied کافی نیست: بارگذاری اولیه و
    // بلافاصله بعد از Reset هر دو باید تیره باشند، حتی اگر Draft==Applied.
    // -----------------------------------------------------------------

    public function test_search_button_is_dark_on_initial_page_load(): void
    {
        Livewire::test(Browse::class)
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->assertDontSee(self::SEARCH_APPLIED_MARKER, false);
    }

    public function test_search_button_is_dark_after_selecting_traveler_before_search(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->assertDontSee(self::SEARCH_APPLIED_MARKER, false);
    }

    public function test_search_button_is_dark_after_selecting_cargo_before_search(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_CARGO)
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->assertDontSee(self::SEARCH_APPLIED_MARKER, false);
    }

    public function test_search_button_is_dark_after_selecting_companion_before_search(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_COMPANION)
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->assertDontSee(self::SEARCH_APPLIED_MARKER, false);
    }

    public function test_search_button_is_dark_after_setting_route_filters_before_search(): void
    {
        Livewire::test(Browse::class)
            ->set('originCountry', 'CA')
            ->set('originCity', 'Vancouver')
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->assertDontSee(self::SEARCH_APPLIED_MARKER, false);
    }

    public function test_search_button_becomes_yellow_after_clicking_search(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->call('search')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false)
            ->assertDontSee(self::SEARCH_DIRTY_MARKER, false);
    }

    public function test_search_button_becomes_dark_again_after_changing_a_filter_post_search(): void
    {
        $component = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->set('originCity', 'Vancouver')
            ->call('search')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false);

        $component
            ->set('destinationCountry', 'IR')
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->assertDontSee(self::SEARCH_APPLIED_MARKER, false);
    }

    public function test_search_button_becomes_yellow_again_after_searching_a_second_time(): void
    {
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->set('originCity', 'Vancouver')
            ->call('search')
            ->set('destinationCountry', 'IR')
            ->call('search')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false)
            ->assertDontSee(self::SEARCH_DIRTY_MARKER, false);
    }

    public function test_search_button_dark_to_yellow_cycle_for_cargo(): void
    {
        $component = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_CARGO)
            ->assertSee(self::SEARCH_DIRTY_MARKER, false);

        $component->call('search')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false);

        $component->set('originCountry', 'CA')
            ->assertSee(self::SEARCH_DIRTY_MARKER, false);
    }

    public function test_search_button_dark_to_yellow_cycle_for_companion(): void
    {
        $component = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_COMPANION)
            ->assertSee(self::SEARCH_DIRTY_MARKER, false);

        $component->call('search')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false);

        $component->set('originCountry', 'CA')
            ->assertSee(self::SEARCH_DIRTY_MARKER, false);
    }

    public function test_search_button_for_all_type_is_yellow_only_after_clicking_search(): void
    {
        // نوع «همه» یک استثنای خودکار-زرد نیست — دقیقاً همان چرخهٔ
        // Dark→Yellow→Dark→Yellow انواع دیگر را دارد.
        $component = Livewire::test(Browse::class)
            ->assertSee(self::SEARCH_DIRTY_MARKER, false);

        $component->set('originCountry', 'CA')
            ->assertSee(self::SEARCH_DIRTY_MARKER, false);

        $component->call('search')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false)
            ->assertDontSee(self::SEARCH_DIRTY_MARKER, false);

        $component->set('originCity', 'Vancouver')
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->assertDontSee(self::SEARCH_APPLIED_MARKER, false);
    }

    public function test_search_button_is_yellow_after_reset_regardless_of_prior_state(): void
    {
        // بازبینی این مرحله — Reset خودش یک اقدام Apply است، نه یک
        // پاک‌سازی صرف (رجوع به docblock Browse::resetFilters()): نتایج
        // بلافاصله بعد از Reset واقعاً همان حالت پاک‌شده/نوع حفظ‌شده را
        // نشان می‌دهند، پس دکمهٔ «جستجو» نباید کاربر را مجبور کند دوباره
        // صریح کلیک کند — از حالت زرد (بعد از یک جستجوی موفق) و از حالت
        // تیره (بدون هیچ جستجویی) هر دو، بعد از Reset باید زرد شود.
        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->call('search')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false)
            ->call('resetFilters')
            ->assertSet('type', Advertisement::TYPE_TRAVELER)
            ->assertSee(self::SEARCH_APPLIED_MARKER, false)
            ->assertDontSee(self::SEARCH_DIRTY_MARKER, false);

        Livewire::test(Browse::class)
            ->set('originCountry', 'CA')
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->call('resetFilters')
            ->assertSet('type', '')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false)
            ->assertDontSee(self::SEARCH_DIRTY_MARKER, false);
    }

    public function test_search_button_becomes_dark_again_after_changing_a_filter_post_reset(): void
    {
        $component = Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->call('resetFilters')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false);

        $component
            ->set('originCountry', 'AU')
            ->assertSee(self::SEARCH_DIRTY_MARKER, false)
            ->assertDontSee(self::SEARCH_APPLIED_MARKER, false);

        $component->call('search')
            ->assertSee(self::SEARCH_APPLIED_MARKER, false)
            ->assertDontSee(self::SEARCH_DIRTY_MARKER, false);
    }

    // -----------------------------------------------------------------
    // دیدپذیری عمومی — باید حتی وقتی Applied Filter دقیقاً مطابقت دارد،
    // آگهی غیرعمومی هرگز نشت نکند.
    // -----------------------------------------------------------------

    public function test_non_public_advertisements_never_leak_into_applied_search_results(): void
    {
        // مارکر Assertion عمداً description است، نه origin_city — چون مقدار
        // originCity انتخاب‌شدهٔ Draft خودش (مستقل از این‌که چه آگهی‌ای
        // واقعاً نتیجه شود) در خودِ x-data کامپوننت city-select بازتاب پیدا
        // می‌کند، پس assertDontSee روی همان مقدار همیشه به‌اشتباه شکست
        // می‌خورد.
        Advertisement::factory()->create([
            'origin_city' => 'PendingStructuredCity',
            'description' => 'Pending traveler unique description marker',
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'type' => Advertisement::TYPE_TRAVELER,
            'origin_country' => 'CA',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
            'travel_date' => '2026-09-01',
        ]);

        Livewire::test(Browse::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->set('originCountry', 'CA')
            ->set('originCity', 'PendingStructuredCity')
            ->set('travelDate', '2026-09-01')
            ->call('search')
            ->assertDontSee('Pending traveler unique description marker');
    }

    public function test_pagination_shows_twelve_per_page(): void
    {
        for ($i = 1; $i <= 13; $i++) {
            Advertisement::factory()->published()->create([
                'origin_city' => "PaginationCity{$i}",
                'published_at' => now()->subMinutes($i),
            ]);
        }

        $component = Livewire::test(Browse::class);

        // جدیدترین (PaginationCity1) در صفحه اول است؛ قدیمی‌ترین
        // (PaginationCity13) در صفحه دوم.
        $component->assertSee('PaginationCity1')->assertDontSee('PaginationCity13');

        $component->call('gotoPage', 2)->assertSee('PaginationCity13');
    }

    public function test_response_does_not_leak_private_or_moderation_fields(): void
    {
        $owner = User::factory()->create(['email' => 'owner-browse@example.com']);
        $owner->phone = '+15559876543';
        $owner->save();

        Advertisement::factory()->for($owner)->published()->create([
            'rejection_reason' => 'should never leak in browse page',
        ]);

        $response = $this->get('/advertisements');

        $response->assertOk();
        $response->assertDontSeeText('should never leak in browse page');
        $response->assertDontSeeText('owner-browse@example.com');
        $response->assertDontSeeText('5559876543');
    }

    // -----------------------------------------------------------------
    // خوانایی/Responsive — متن مسیر طولانی نباید Truncate/Nowrap شود.
    // -----------------------------------------------------------------

    public function test_a_long_route_is_not_truncated_on_the_browse_page(): void
    {
        $longCity = trim(str_repeat('Verylongcityname ', 10));
        Advertisement::factory()->published()->create(['origin_city' => $longCity]);

        $response = Livewire::test(Browse::class);

        $response->assertSee($longCity);
        $response->assertDontSee('class="truncate', false);
        $response->assertDontSee('text-nowrap', false);
    }
}
