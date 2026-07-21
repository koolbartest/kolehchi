<?php

namespace Tests\Feature\Api;

use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 10B-1 — HTTP wiring coverage for the reviewer-only
 * Admin\TravelerVerificationController (approve/reject/expire). Full
 * authorization/transition rule coverage already lives in
 * tests/Feature/TravelerVerification/TravelerVerification{Policy,Service}Test.php
 * (Slice 10A) — this test focuses on auth, routing (admin.staff group), and
 * response shape.
 */
class TravelerVerificationModerationApiTest extends TestCase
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

    private function asUser(User $user)
    {
        return $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user));
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function makeModerator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        return $moderator;
    }

    // -----------------------------------------------------------------
    // approve
    // -----------------------------------------------------------------

    public function test_moderator_with_permission_can_approve_a_pending_request(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/approve");

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', TravelerVerification::STATUS_APPROVED);
    }

    public function test_admin_role_alone_cannot_approve(): void
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $verification = TravelerVerification::factory()->create();

        $response = $this->asUser($admin)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/approve");

        $response->assertStatus(403);
    }

    public function test_regular_user_cannot_access_moderation_endpoints(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->create();

        $response = $this->asUser($user)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/approve");

        $response->assertStatus(403);
    }

    public function test_unauthenticated_request_cannot_access_moderation_endpoints(): void
    {
        $verification = TravelerVerification::factory()->create();

        $response = $this->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/approve");

        $response->assertStatus(401);
    }

    public function test_suspended_moderator_cannot_approve(): void
    {
        $moderator = User::factory()->suspended()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');
        $verification = TravelerVerification::factory()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/approve");

        $response->assertStatus(403);
    }

    public function test_unverified_moderator_cannot_approve(): void
    {
        $moderator = User::factory()->unverified()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');
        $verification = TravelerVerification::factory()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/approve");

        $response->assertStatus(403);
    }

    public function test_approving_an_already_approved_request_does_not_succeed(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->approved()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/approve");

        $response->assertJsonPath('success', false);
        $this->assertDatabaseHas('traveler_verifications', ['id' => $verification->id, 'status' => TravelerVerification::STATUS_APPROVED]);
    }

    // -----------------------------------------------------------------
    // reject
    // -----------------------------------------------------------------

    public function test_moderator_can_reject_with_reason(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/reject", [
            'reason' => 'Flight date does not match advertisement',
        ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', TravelerVerification::STATUS_REJECTED);
        $response->assertJsonPath('data.rejection_reason', 'Flight date does not match advertisement');
    }

    public function test_rejecting_an_already_rejected_request_does_not_succeed(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->rejected()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/reject");

        $response->assertJsonPath('success', false);
    }

    // -----------------------------------------------------------------
    // expire
    // -----------------------------------------------------------------

    public function test_moderator_can_expire_an_approved_request(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->approved()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/expire");

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', TravelerVerification::STATUS_EXPIRED);
    }

    public function test_expiring_a_pending_request_does_not_succeed(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/expire");

        $response->assertJsonPath('success', false);
        $this->assertDatabaseHas('traveler_verifications', ['id' => $verification->id, 'status' => TravelerVerification::STATUS_PENDING]);
    }

    public function test_regular_user_cannot_expire(): void
    {
        $user = $this->makeUser();
        $verification = TravelerVerification::factory()->approved()->create();

        $response = $this->asUser($user)->postJson("/api/v1/admin/traveler-verifications/{$verification->id}/expire");

        $response->assertStatus(403);
    }

    // -----------------------------------------------------------------
    // reviewer cancel via shared endpoint, from the admin actor's side
    // -----------------------------------------------------------------

    public function test_moderator_can_cancel_an_approved_request(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->approved()->create();

        $response = $this->asUser($moderator)->postJson("/api/v1/traveler-verifications/{$verification->id}/cancel");

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', TravelerVerification::STATUS_CANCELLED);
    }
}
