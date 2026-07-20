<?php

namespace Tests\Unit;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * پایه دامنه آگهی‌ها — Phase 2، کوچک‌ترین برش امن اول. این تست فقط رفتار
 * مدل/دیتابیس را می‌سنجد (Factory، Cast‌ها، Relationship‌ها، Scope‌ها، و
 * قید booted() برای بازگشت آگهی «مسافر» منتشرشده به pending_review هنگام
 * تغییر فیلد عمومی/محتوایی — تصمیم محصول Phase 2 مورد ۲). هیچ
 * Service/Controller/Policy ای هنوز وجود ندارد تا تست شود.
 */
class AdvertisementTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_creates_advertisement_with_pending_review_default_status(): void
    {
        $advertisement = Advertisement::factory()->create();

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->status);
        $this->assertContains($advertisement->type, Advertisement::TYPES);
    }

    public function test_belongs_to_owning_user(): void
    {
        $user = User::factory()->create();
        $advertisement = Advertisement::factory()->for($user)->create();

        $this->assertTrue($advertisement->user->is($user));
    }

    public function test_belongs_to_approving_staff_user(): void
    {
        $staff = User::factory()->create();
        $advertisement = Advertisement::factory()->create(['approved_by' => $staff->id]);

        $this->assertTrue($advertisement->approvedBy->is($staff));
    }

    public function test_meta_json_is_cast_to_array(): void
    {
        $advertisement = Advertisement::factory()->create(['meta_json' => ['weight_kg' => 12.5]]);

        $fresh = $advertisement->fresh();

        $this->assertIsArray($fresh->meta_json);
        $this->assertSame(12.5, $fresh->meta_json['weight_kg']);
    }

    public function test_travel_date_and_price_are_cast(): void
    {
        $advertisement = Advertisement::factory()->create(['travel_date' => '2026-08-01', 'price' => 99.9]);

        $fresh = $advertisement->fresh();

        $this->assertInstanceOf(Carbon::class, $fresh->travel_date);
        $this->assertSame('99.90', $fresh->price);
    }

    public function test_status_helper_methods_reflect_current_status(): void
    {
        $advertisement = Advertisement::factory()->published()->create();

        $this->assertTrue($advertisement->isPublished());
        $this->assertFalse($advertisement->isPendingReview());
        $this->assertFalse($advertisement->isRejected());
        $this->assertFalse($advertisement->isExpired());
    }

    public function test_scope_of_type_filters_by_type(): void
    {
        Advertisement::factory()->cargo()->create();
        Advertisement::factory()->traveler()->create();

        $this->assertSame(1, Advertisement::ofType(Advertisement::TYPE_TRAVELER)->count());
    }

    public function test_scope_published_only_returns_published_ads(): void
    {
        Advertisement::factory()->create();
        Advertisement::factory()->published()->create();

        $this->assertSame(1, Advertisement::published()->count());
    }

    public function test_scope_pending_review_only_returns_pending_ads(): void
    {
        Advertisement::factory()->create();
        Advertisement::factory()->published()->create();

        $this->assertSame(1, Advertisement::pendingReview()->count());
    }

    public function test_scope_for_route_filters_by_origin_and_destination_city(): void
    {
        Advertisement::factory()->create(['origin_city' => 'Vancouver', 'destination_city' => 'Tehran']);
        Advertisement::factory()->create(['origin_city' => 'Toronto', 'destination_city' => 'Tehran']);

        $this->assertSame(1, Advertisement::forRoute('Vancouver', 'Tehran')->count());
        $this->assertSame(2, Advertisement::forRoute(null, 'Tehran')->count());
    }

    public function test_scope_owned_by_filters_by_user(): void
    {
        $user = User::factory()->create();
        Advertisement::factory()->for($user)->create();
        Advertisement::factory()->create();

        $this->assertSame(1, Advertisement::ownedBy($user->id)->count());
    }

    public function test_editing_material_field_on_published_traveler_ad_returns_to_pending_review(): void
    {
        $advertisement = Advertisement::factory()->traveler()->published()->create();

        $advertisement->update(['title' => 'Updated title']);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->fresh()->status);
    }

    public function test_editing_material_field_on_published_cargo_ad_stays_published(): void
    {
        $advertisement = Advertisement::factory()->cargo()->published()->create();

        $advertisement->update(['title' => 'Updated title']);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_editing_material_field_on_published_companion_ad_stays_published(): void
    {
        $advertisement = Advertisement::factory()->companion()->published()->create();

        $advertisement->update(['description' => 'Updated description']);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_administrative_field_change_does_not_trigger_re_review(): void
    {
        $advertisement = Advertisement::factory()->traveler()->published()->create();

        $advertisement->update(['approved_at' => now()]);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_explicit_status_change_is_not_overridden_by_material_field_guard(): void
    {
        $advertisement = Advertisement::factory()->traveler()->published()->create();

        $advertisement->update(['status' => Advertisement::STATUS_EXPIRED, 'title' => 'Changed too']);

        $this->assertSame(Advertisement::STATUS_EXPIRED, $advertisement->fresh()->status);
    }

    public function test_material_field_edit_on_traveler_ad_that_is_not_yet_published_does_not_change_status(): void
    {
        $advertisement = Advertisement::factory()->traveler()->create(); // pending_review

        $advertisement->update(['title' => 'Updated title']);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->fresh()->status);
    }

    public function test_soft_deletes_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create();

        $advertisement->delete();

        $this->assertSoftDeleted($advertisement);
    }

    public function test_scope_expired_returns_only_expired_advertisements(): void
    {
        Advertisement::factory()->published()->create();
        Advertisement::factory()->expired()->create();

        $this->assertSame(1, Advertisement::expired()->count());
    }

    public function test_scope_due_for_expiration_returns_only_published_ads_past_their_expiry(): void
    {
        Advertisement::factory()->published()->create(['expires_at' => now()->addDays(5)]);
        $due = Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW, 'expires_at' => now()->subDay()]);
        Advertisement::factory()->expired()->create();

        $result = Advertisement::dueForExpiration()->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($due));
    }

    public function test_is_due_for_expiration_reflects_published_status_and_past_expiry(): void
    {
        $due = Advertisement::factory()->published()->create(['expires_at' => now()->subMinute()]);
        $notDueYet = Advertisement::factory()->published()->create(['expires_at' => now()->addDay()]);
        $noExpiry = Advertisement::factory()->published()->create(['expires_at' => null]);
        $alreadyExpired = Advertisement::factory()->expired()->create();

        $this->assertTrue($due->isDueForExpiration());
        $this->assertFalse($notDueYet->isDueForExpiration());
        $this->assertFalse($noExpiry->isDueForExpiration());
        $this->assertFalse($alreadyExpired->isDueForExpiration());
    }

    public function test_is_suspended_and_is_archived_helpers(): void
    {
        $suspended = Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);
        $archived = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);

        $this->assertTrue($suspended->isSuspended());
        $this->assertFalse($suspended->isArchived());
        $this->assertTrue($archived->isArchived());
        $this->assertFalse($archived->isSuspended());
    }

    // -----------------------------------------------------------------
    // Phase 2 Slice 3 — قابل‌مشاهده برای عموم (scopePubliclyVisible /
    // isPubliclyVisible) و effectivelyExpired
    // -----------------------------------------------------------------

    public function test_is_publicly_visible_true_for_published_ad_without_expiry(): void
    {
        $advertisement = Advertisement::factory()->published()->create(['expires_at' => null]);

        $this->assertTrue($advertisement->isPubliclyVisible());
    }

    public function test_is_publicly_visible_true_for_published_ad_with_future_expiry(): void
    {
        $advertisement = Advertisement::factory()->published()->create(['expires_at' => now()->addDays(5)]);

        $this->assertTrue($advertisement->isPubliclyVisible());
    }

    public function test_is_publicly_visible_false_for_published_ad_with_past_expiry(): void
    {
        $advertisement = Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);

        $this->assertFalse($advertisement->isPubliclyVisible());
    }

    public function test_is_publicly_visible_false_for_pending_rejected_suspended_and_archived(): void
    {
        $pending = Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        $rejected = Advertisement::factory()->create(['status' => Advertisement::STATUS_REJECTED]);
        $suspended = Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);
        $archived = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);

        $this->assertFalse($pending->isPubliclyVisible());
        $this->assertFalse($rejected->isPubliclyVisible());
        $this->assertFalse($suspended->isPubliclyVisible());
        $this->assertFalse($archived->isPubliclyVisible());
    }

    public function test_scope_publicly_visible_excludes_stale_published_and_non_published(): void
    {
        $visible = Advertisement::factory()->published()->create(['expires_at' => null]);
        Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);

        $result = Advertisement::publiclyVisible()->get();

        $this->assertCount(1, $result);
        $this->assertTrue($result->first()->is($visible));
    }

    public function test_scope_effectively_expired_matches_formally_expired_and_stale_published(): void
    {
        $formallyExpired = Advertisement::factory()->expired()->create();
        $stalePublished = Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);
        Advertisement::factory()->published()->create(['expires_at' => null]);
        Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $result = Advertisement::effectivelyExpired()->get();

        $this->assertCount(2, $result);
        $this->assertTrue($result->contains(fn ($ad) => $ad->is($formallyExpired)));
        $this->assertTrue($result->contains(fn ($ad) => $ad->is($stalePublished)));
    }
}
