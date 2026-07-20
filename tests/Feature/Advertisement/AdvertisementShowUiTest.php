<?php

namespace Tests\Feature\Advertisement;

use App\Models\Advertisement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 5 — پوشش صفحه عمومی جزئیات آگهی. دقیقاً همان ماتریس
 * دیدپذیری Api\AdvertisementController::show() (Slice 3) از طریق
 * Advertisement::isPubliclyVisible() اجرا می‌شود — این تست تأیید می‌کند
 * همان قید از مسیر Web/Livewire هم عبور می‌کند، بدون تکرار منطق.
 */
class AdvertisementShowUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_can_view_published_advertisement_detail(): void
    {
        $advertisement = Advertisement::factory()->published()->create(['title' => 'My Cargo Ad', 'description' => 'Full details here']);

        $response = $this->get("/advertisements/{$advertisement->id}");

        $response->assertOk();
        $response->assertSeeText('My Cargo Ad');
        $response->assertSeeText('Full details here');
    }

    public function test_owner_name_is_shown_without_contact_details(): void
    {
        $owner = User::factory()->create(['name' => 'John Owner', 'email' => 'john-owner@example.com']);
        $owner->phone = '+15551239876';
        $owner->save();

        $advertisement = Advertisement::factory()->for($owner)->published()->create();

        $response = $this->get("/advertisements/{$advertisement->id}");

        $response->assertOk();
        $response->assertSeeText('John Owner');
        $response->assertDontSeeText('john-owner@example.com');
        $response->assertDontSeeText('5551239876');
    }

    public function test_returns_404_for_nonexistent_advertisement(): void
    {
        $this->get('/advertisements/999999')->assertNotFound();
    }

    public function test_returns_404_for_pending_review_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $this->get("/advertisements/{$advertisement->id}")->assertNotFound();
    }

    public function test_returns_404_for_rejected_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_REJECTED]);

        $this->get("/advertisements/{$advertisement->id}")->assertNotFound();
    }

    public function test_returns_404_for_suspended_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);

        $this->get("/advertisements/{$advertisement->id}")->assertNotFound();
    }

    public function test_returns_404_for_archived_advertisement(): void
    {
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);

        $this->get("/advertisements/{$advertisement->id}")->assertNotFound();
    }

    public function test_returns_404_for_formally_expired_advertisement(): void
    {
        $advertisement = Advertisement::factory()->expired()->create();

        $this->get("/advertisements/{$advertisement->id}")->assertNotFound();
    }

    public function test_returns_404_for_published_advertisement_past_its_expiry(): void
    {
        $advertisement = Advertisement::factory()->published()->create(['expires_at' => now()->subDay()]);

        $this->get("/advertisements/{$advertisement->id}")->assertNotFound();
    }

    public function test_returns_404_for_soft_deleted_advertisement(): void
    {
        $advertisement = Advertisement::factory()->published()->create();
        $advertisement->delete();

        $this->get("/advertisements/{$advertisement->id}")->assertNotFound();
    }
}
