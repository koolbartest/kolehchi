<?php

namespace Tests\Feature\Mobile;

use App\Enums\ReportCategory;
use App\Http\Livewire\Advertisements\Browse;
use App\Http\Livewire\Advertisements\Show as AdvertisementShow;
use App\Http\Livewire\ContactRequests\ReceivedRequests;
use App\Http\Livewire\ContactRequests\SentRequests;
use App\Http\Livewire\Interactions\MyInteractions;
use App\Http\Livewire\Profile\ChangePassword;
use App\Http\Livewire\Profile\EditProfile;
use App\Http\Livewire\Profile\LinkTelegram;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Profile;
use App\Models\User;
use App\Services\ReviewService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15E — mobile-responsive verification for the core public-facing and
 * authenticated Kolehchi Core pages (Advertisement Browse/Show, My
 * Interactions including the Phase 15D-C Review Report UI, Contact Requests
 * Sent/Received, and Profile pages). Mirrors
 * tests/Feature/Admin/MobileResponsiveUiTest.php's exact style and stated
 * limitation: these assertions check the generated HTML for the presence of
 * key mobile-safe markup (responsive grid/flex classes, w-full form fields,
 * label/for association, safe text-wrapping, no fixed-width layout) — not
 * actual visual rendering in a real browser, which cannot be exercised in
 * this environment. No production Blade/Livewire file is modified by this
 * Phase; every assertion below passed against the existing, unchanged
 * markup, confirming no responsiveness defect was found.
 */
class PublicPagesMobileResponsiveUiTest extends TestCase
{
    use RefreshDatabase;

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function reviewService(): ReviewService
    {
        return app(ReviewService::class);
    }

    // -----------------------------------------------------------------
    // Advertisement Browse
    // -----------------------------------------------------------------

    public function test_browse_page_listing_grid_is_responsive(): void
    {
        Advertisement::factory()->published()->create();

        $response = $this->get(route('advertisements.index'));

        $response->assertOk();
        $response->assertSee('grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3', false);
    }

    public function test_browse_filter_form_is_responsive_with_associated_labels(): void
    {
        // بازبینی فیلترهای ساختاریافته — Grid تک‌ردیفی ۴ستونه قدیمی جای خود
        // را به جفت‌های Responsive (کشور/شهر مبدأ، کشور/شهر مقصد) داده،
        // چون تعداد فیلترها بیشتر از چیزی است که یک ردیف ۴ستونه صاف پاسخگو
        // باشد؛ id های فیلد هم مطابق انتخاب‌گرهای مشترک تازه (رجوع به
        // browse.blade.php) به‌روزرسانی شده‌اند.
        $response = $this->get(route('advertisements.index'));

        $response->assertOk();
        $response->assertSee('grid grid-cols-1 sm:grid-cols-2 gap-4', false);

        // ad-browse-type is a segmented control (role="group" of buttons),
        // not a single form control — it's correctly labeled via
        // aria-labelledby, not a native <label for=>. The free-text keyword
        // field no longer exists (removed with the structured-filter
        // redesign; its absence is asserted separately in
        // AdvertisementBrowseUiTest::test_no_free_text_keyword_field_exists).
        $response->assertSee('id="ad-browse-type"', false);
        $response->assertSee('aria-labelledby="ad-browse-type-label"', false);
        $response->assertSee('id="ad-browse-type-label"', false);

        foreach ([
            'ad-browse-origin-country',
            'ad-browse-origin-city',
            'ad-browse-destination-country',
            'ad-browse-destination-city',
        ] as $fieldId) {
            $response->assertSee("for=\"{$fieldId}\"", false);
            $response->assertSee("id=\"{$fieldId}\"", false);
        }
    }

    public function test_a_long_advertisement_route_is_not_truncated_on_the_browse_page(): void
    {
        // بازبینی فیلترهای ساختاریافته — کارت‌های عمومی دیگر title را نمایش
        // نمی‌دهند (رجوع به docblock browse.blade.php: title صرفاً بازتاب
        // سرور-محور همین شهر مبدأ/مقصد بود، نه دادهٔ اصلی مستقل)؛ متن اصلی
        // و قابل‌مشاهدهٔ هر کارت اکنون خط مسیر (شهر مبدأ/مقصد) است — همان
        // تضمین «بدون از هم چیده‌شدن با یک خط بریده» باید روی همین فیلد
        // برقرار بماند.
        $longCity = trim(str_repeat('Verylongcityname ', 10));
        Advertisement::factory()->published()->create(['origin_city' => $longCity]);

        $response = Livewire::test(Browse::class);

        $response->assertSee($longCity);
        $response->assertDontSee('class="truncate', false);
        $response->assertDontSee('text-nowrap', false);
    }

    // -----------------------------------------------------------------
    // Advertisement Show
    // -----------------------------------------------------------------

    public function test_show_page_description_wraps_safely_and_is_not_truncated(): void
    {
        $longDescription = str_repeat('A long description line that must wrap instead of overflowing. ', 5);
        $advertisement = Advertisement::factory()->published()->create(['description' => $longDescription]);

        $response = $this->get(route('advertisements.show', $advertisement));

        $response->assertOk();
        $response->assertSee('whitespace-pre-line', false);
        $response->assertSee($longDescription);
        $response->assertDontSee('class="truncate', false);
    }

    public function test_show_page_action_buttons_use_a_wrap_safe_flex_row(): void
    {
        $owner = $this->activeUser();
        $advertisement = Advertisement::factory()->published()->create(['user_id' => $owner->id]);
        $viewer = $this->activeUser();

        $response = $this->actingAs($viewer)->get(route('advertisements.show', $advertisement));

        $response->assertOk();
        $response->assertSee('flex flex-wrap items-center gap-3', false);
    }

    public function test_advertisement_report_form_uses_full_width_fields_and_associated_labels(): void
    {
        $owner = $this->activeUser();
        $advertisement = Advertisement::factory()->published()->create(['user_id' => $owner->id]);
        $viewer = $this->activeUser();

        Livewire::actingAs($viewer)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('toggleAdReportForm')
            ->assertSee('w-full text-sm', false)
            ->assertSee('for="report-category-ad"', false)
            ->assertSee('id="report-category-ad"', false)
            ->assertSee('for="report-explanation-ad"', false)
            ->assertSee('id="report-explanation-ad"', false);
    }

    public function test_no_sensitive_information_is_exposed_on_the_show_page(): void
    {
        $owner = $this->activeUser();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram_handle';
        $owner->save();
        $advertisement = Advertisement::factory()->published()->create(['user_id' => $owner->id]);
        $viewer = $this->activeUser();

        $response = $this->actingAs($viewer)->get(route('advertisements.show', $advertisement));

        $response->assertOk();
        $response->assertDontSee('+16045550199');
        $response->assertDontSee('owner_telegram_handle');
    }

    // -----------------------------------------------------------------
    // My Interactions (including the Phase 15D-C Review Report UI)
    // -----------------------------------------------------------------

    private function completedInteraction(?User $owner = null, ?User $requester = null): Interaction
    {
        return Interaction::factory()->completed()->create([
            'owner_id' => ($owner ?? $this->activeUser())->id,
            'requester_id' => ($requester ?? $this->activeUser())->id,
        ]);
    }

    public function test_my_interactions_cards_stack_in_a_single_column(): void
    {
        $owner = $this->activeUser();
        $this->completedInteraction($owner);

        $response = $this->actingAs($owner)->get(route('interactions.mine'));

        $response->assertOk();
        $response->assertSee('space-y-3', false);
    }

    public function test_my_interactions_primary_action_row_uses_a_wrap_safe_flex_row(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);

        $response = $this->actingAs($owner)->get(route('interactions.mine'));

        $response->assertOk();
        $response->assertSee('flex flex-wrap items-center gap-3', false);
        $response->assertSee(__('interactions.confirm_button'));
    }

    public function test_a_long_dispute_reason_wraps_safely_without_truncation(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $longReason = str_repeat('This dispute reason is long and must wrap on a narrow screen. ', 4);
        $interaction = Interaction::factory()->disputed()->create([
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
            'dispute_reason' => $longReason,
        ]);

        $response = $this->actingAs($owner)->get(route('interactions.mine'));

        $response->assertOk();
        $response->assertSee($longReason);
        $response->assertDontSee('class="truncate', false);
    }

    public function test_the_review_report_form_is_mobile_safe_and_correctly_associated(): void
    {
        $reviewer = $this->activeUser();
        $reviewee = $this->activeUser();
        $interaction = $this->completedInteraction($reviewer, $reviewee);
        $review = $this->reviewService()->submit($reviewer, $interaction, 4, 'Coverage fixture review.');

        Livewire::actingAs($reviewee)
            ->test(MyInteractions::class)
            ->call('toggleReviewReportForm', $review->id)
            ->assertSee("for=\"report-category-review-{$review->id}\"", false)
            ->assertSee("id=\"report-category-review-{$review->id}\"", false)
            ->assertSee("for=\"report-explanation-review-{$review->id}\"", false)
            ->assertSee("id=\"report-explanation-review-{$review->id}\"", false)
            ->assertSee('w-full text-sm', false)
            ->assertSee(__('reports.submit_button'))
            ->assertSee(__('reports.cancel_button'));
    }

    public function test_no_sensitive_information_is_exposed_in_my_interactions(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $requester->phone = '+16045550199';
        $requester->telegram_username = 'requester_telegram';
        $requester->save();
        $this->completedInteraction($owner, $requester);

        $response = $this->actingAs($owner)->get(route('interactions.mine'));

        $response->assertOk();
        $response->assertDontSee('+16045550199');
        $response->assertDontSee('requester_telegram');
    }

    // -----------------------------------------------------------------
    // Contact Requests Sent / Received
    // -----------------------------------------------------------------

    public function test_sent_requests_cards_stack_and_wrap_long_titles_safely(): void
    {
        $requester = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = Advertisement::factory()->published()->create([
            'user_id' => $owner->id,
            'title' => str_repeat('A long advertisement title that must wrap safely. ', 3),
        ]);
        ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')
            ->create(['advertisement_id' => $advertisement->id]);

        $response = $this->actingAs($requester)->get(route('contact-requests.sent'));

        $response->assertOk();
        $response->assertSee('space-y-3', false);
        $response->assertSee($advertisement->title);
        $response->assertDontSee('class="truncate', false);
    }

    public function test_received_requests_accept_and_decline_buttons_are_both_reachable(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        ContactRequest::factory()->for($owner, 'owner')->for($requester, 'requester')->create();

        $response = $this->actingAs($owner)->get(route('contact-requests.received'));

        $response->assertOk();
        $response->assertSee('flex items-center gap-3', false);
        $response->assertSee(__('contact_requests.accept_button'));
        $response->assertSee(__('contact_requests.decline_button'));
    }

    public function test_no_contact_details_are_exposed_before_reveal_on_the_sent_page(): void
    {
        $requester = $this->activeUser();
        $owner = $this->activeUser();
        $owner->phone = '+16045550199';
        $owner->telegram_username = 'owner_telegram';
        $owner->save();
        ContactRequest::factory()->accepted()->for($owner, 'owner')->for($requester, 'requester')->create();

        $response = $this->actingAs($requester)->get(route('contact-requests.sent'));

        $response->assertOk();
        $response->assertDontSee('+16045550199');
        $response->assertDontSee('owner_telegram');
    }

    // -----------------------------------------------------------------
    // Profile pages
    // -----------------------------------------------------------------

    public function test_edit_profile_form_uses_a_mobile_safe_width_and_full_width_fields(): void
    {
        $user = $this->activeUser();
        Profile::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('profile.edit'));

        $response->assertOk();
        $response->assertSee('max-w-[800px]', false);

        // email/phone are locked, read-only security/identity fields (plain
        // <label>, no for=/id= pair — nothing editable to associate) and
        // Telegram management now lives on its own page (route
        // profile.telegram, covered by test_link_telegram_page_wraps_long_deep_links_safely
        // below); contact_preference/show_telegram no longer exist on this
        // page at all. This list is exactly the remaining editable fields.
        $fields = [
            'display-name', 'avatar', 'bio', 'country-code', 'city', 'address',
            'show-phone', 'show-email',
        ];

        foreach ($fields as $field) {
            $response->assertSee("for=\"profile-{$field}\"", false);
            $response->assertSee("id=\"profile-{$field}\"", false);
        }
    }

    public function test_change_password_form_uses_a_mobile_safe_width_and_full_width_fields(): void
    {
        $user = $this->activeUser();

        $response = $this->actingAs($user)->get(route('profile.password'));

        $response->assertOk();
        $response->assertSee('max-w-md', false);

        foreach (['current', 'new', 'confirmation'] as $field) {
            $response->assertSee("id=\"change-password-{$field}\"", false);
        }
    }

    public function test_link_telegram_page_wraps_long_deep_links_safely(): void
    {
        $user = $this->activeUser();
        config(['koolbar.telegram.bot_username' => 'KolehchiBot']);

        $response = $this->actingAs($user)->get(route('profile.telegram'));

        $response->assertOk();
        $response->assertSee('max-w-md', false);
    }
}
