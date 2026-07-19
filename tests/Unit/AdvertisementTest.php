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
}
