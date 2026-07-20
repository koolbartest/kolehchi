<?php

namespace Tests\Feature\Api;

use App\Models\Advertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 4 — پوشش گردش‌کار مدیریتی آگهی از طریق
 * /api/v1/admin/advertisements/*. این Controller فقط Wrapper نازک روی
 * AdvertisementService است؛ پوشش کامل قوانین مجوزدهی/انتقال وضعیت قبلاً در
 * tests/Feature/Advertisement/AdvertisementServiceTest.php (Slice 2) انجام
 * شده — این تست تمرکزش روی سیم‌کشی HTTP (admin.staff، ساختار پاسخ) است.
 */
class AdvertisementModerationApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function tokenFor(User $user): string
    {
        return $user->createToken('test')->plainTextToken;
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function asUser(User $user)
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user));
    }

    // -----------------------------------------------------------------
    // approve / reject
    // -----------------------------------------------------------------

    public function test_admin_can_approve_pending_review_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/approve");

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', Advertisement::STATUS_PUBLISHED);
    }

    public function test_admin_can_reject_pending_review_advertisement_with_reason(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/reject", [
            'reason' => 'Missing route details',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', Advertisement::STATUS_REJECTED);
        $this->assertDatabaseHas('advertisements', ['id' => $advertisement->id, 'rejection_reason' => 'Missing route details']);
    }

    public function test_reject_response_never_leaks_rejection_reason_field(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/reject", [
            'reason' => 'should not appear in response',
        ]);

        $response->assertStatus(200);
        $this->assertArrayNotHasKey('rejection_reason', $response->json('data'));
    }

    // -----------------------------------------------------------------
    // suspend / restore
    // -----------------------------------------------------------------

    public function test_admin_can_suspend_published_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/suspend", [
            'reason' => 'Reported by another user',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', Advertisement::STATUS_SUSPENDED);
    }

    public function test_admin_can_restore_suspended_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();
        $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/suspend");

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/restore");

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', Advertisement::STATUS_PUBLISHED);
    }

    // -----------------------------------------------------------------
    // archive
    // -----------------------------------------------------------------

    public function test_admin_can_archive_published_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/archive");

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', Advertisement::STATUS_ARCHIVED);
    }

    // -----------------------------------------------------------------
    // مجوزدهی
    // -----------------------------------------------------------------

    public function test_regular_user_cannot_access_moderation_endpoints(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->asUser($user)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/approve");

        $response->assertStatus(403);
    }

    public function test_unauthenticated_request_cannot_access_moderation_endpoints(): void
    {
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->postJson("/api/v1/admin/advertisements/{$advertisement->id}/approve");

        $response->assertStatus(401);
    }

    public function test_moderator_without_permission_cannot_approve(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/approve");

        $response->assertStatus(403);
    }

    public function test_moderator_with_manage_advertisements_permission_can_approve(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('manage-advertisements');
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/approve");

        $response->assertStatus(200);
    }

    public function test_unverified_admin_gets_403_on_moderation_endpoint(): void
    {
        $admin = User::factory()->unverified()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/approve");

        $response->assertStatus(403);
    }

    public function test_suspended_admin_cannot_moderate(): void
    {
        $admin = User::factory()->suspended()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->traveler()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/approve");

        $response->assertStatus(403);
    }

    // -----------------------------------------------------------------
    // انتقال وضعیت نامعتبر
    // -----------------------------------------------------------------

    public function test_approving_an_already_published_advertisement_does_not_succeed(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/advertisements/{$advertisement->id}/approve");

        $response->assertJsonPath('success', false);
        $this->assertDatabaseHas('advertisements', ['id' => $advertisement->id, 'status' => Advertisement::STATUS_PUBLISHED]);
    }
}
