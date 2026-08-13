<?php

namespace Tests\Feature\Api;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 10B-1 — HTTP wiring coverage for the owner/shared
 * TravelerVerificationController (store/index/show/cancel). Full
 * authorization/transition rule coverage already lives in
 * tests/Feature/TravelerVerification/TravelerVerification{Policy,Service}Test.php
 * (Slice 10A) — this test focuses on auth, routing, response shape, and the
 * private-field/nullable-advertisement contract this Controller must not
 * break.
 */
class TravelerVerificationApiTest extends TestCase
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

    private function baseData(): array
    {
        return [
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'flight_date' => now()->addDays(14)->toDateString(),
            'contact_phone' => '+16045550100',
            'notes' => 'Test notes',
        ];
    }

    // -----------------------------------------------------------------
    // store()
    // -----------------------------------------------------------------

    public function test_authenticated_user_can_register_a_traveler_verification(): void
    {
        $user = $this->makeUser();

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $this->baseData());

        $response->assertStatus(201);
        $response->assertJsonPath('data.status', TravelerVerification::STATUS_PENDING);
        $response->assertJsonPath('data.owner.id', $user->id);
        $this->assertDatabaseHas('traveler_verifications', ['user_id' => $user->id, 'status' => TravelerVerification::STATUS_PENDING]);
    }

    public function test_unauthenticated_request_cannot_register(): void
    {
        $response = $this->postJson('/api/v1/traveler-verifications', $this->baseData());

        $response->assertStatus(401);
    }

    public function test_unverified_user_cannot_register(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $this->baseData());

        $response->assertStatus(403);
    }

    public function test_suspended_user_cannot_register(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $this->baseData());

        $response->assertStatus(403);
    }

    public function test_register_requires_flight_date(): void
    {
        $user = $this->makeUser();

        $data = $this->baseData();
        unset($data['flight_date']);

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $data);

        $response->assertStatus(422);
    }

    public function test_register_without_advertisement_id_leaves_it_null(): void
    {
        $user = $this->makeUser();

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $this->baseData());

        $response->assertStatus(201);
        $response->assertJsonPath('data.advertisement_id', null);
    }

    public function test_register_can_link_an_existing_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->for($user)->traveler()->create();

        $data = $this->baseData();
        $data['advertisement_id'] = $advertisement->id;

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $data);

        $response->assertStatus(201);
        $response->assertJsonPath('data.advertisement_id', $advertisement->id);
    }

    /**
     * Security rule: advertisement_id must never be trusted from the
     * client without an ownership check — this is what
     * AdvertisementEligibilityService::ensureTravelerApprovable() later
     * relies on as the sole per-advertisement authorization boundary.
     */
    public function test_register_rejects_an_advertisement_belonging_to_another_user(): void
    {
        $user = $this->makeUser();
        $otherUsersAdvertisement = Advertisement::factory()->traveler()->create();

        $data = $this->baseData();
        $data['advertisement_id'] = $otherUsersAdvertisement->id;

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $data);

        $response->assertStatus(500);
        $this->assertDatabaseMissing('traveler_verifications', ['user_id' => $user->id]);
    }

    public function test_register_rejects_an_advertisement_that_is_not_type_traveler(): void
    {
        $user = $this->makeUser();
        $cargoAdvertisement = Advertisement::factory()->for($user)->cargo()->create();

        $data = $this->baseData();
        $data['advertisement_id'] = $cargoAdvertisement->id;

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $data);

        $response->assertStatus(500);
        $this->assertDatabaseMissing('traveler_verifications', ['user_id' => $user->id]);
    }

    public function test_register_ignores_submitted_status_and_uses_authenticated_actor(): void
    {
        $user = $this->makeUser();
        $other = User::factory()->create();

        $data = $this->baseData();
        $data['user_id'] = $other->id;
        $data['status'] = TravelerVerification::STATUS_APPROVED;

        $response = $this->asUser($user)->postJson('/api/v1/traveler-verifications', $data);

        $response->assertStatus(201);
        $response->assertJsonPath('data.owner.id', $user->id);
        $response->assertJsonPath('data.status', TravelerVerification::STATUS_PENDING);
    }

    // -----------------------------------------------------------------
    // index() — owner vs reviewer visibility
    // -----------------------------------------------------------------

    public function test_owner_only_sees_own_requests_in_index(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        TravelerVerification::factory()->for($owner)->create();
        TravelerVerification::factory()->for($other)->create();

        $response = $this->asUser($owner)->getJson('/api/v1/traveler-verifications');

        $response->assertStatus(200);
        $this->assertCount(1, $response->json('data'));
    }

    public function test_reviewer_sees_all_requests_in_index(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        TravelerVerification::factory()->for($owner)->create();
        TravelerVerification::factory()->for($other)->create();
        $moderator = $this->makeModerator();

        $response = $this->asUser($moderator)->getJson('/api/v1/traveler-verifications');

        $response->assertStatus(200);
        $this->assertCount(2, $response->json('data'));
    }

    public function test_unauthenticated_request_cannot_list(): void
    {
        $response = $this->getJson('/api/v1/traveler-verifications');

        $response->assertStatus(401);
    }

    // -----------------------------------------------------------------
    // show()
    // -----------------------------------------------------------------

    public function test_owner_can_view_own_request_detail(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $response = $this->asUser($owner)->getJson("/api/v1/traveler-verifications/{$verification->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.id', $verification->id);
    }

    public function test_non_owner_regular_user_cannot_view_others_request_detail(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $response = $this->asUser($other)->getJson("/api/v1/traveler-verifications/{$verification->id}");

        $response->assertStatus(403);
    }

    public function test_reviewer_can_view_others_request_detail(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();
        $moderator = $this->makeModerator();

        $response = $this->asUser($moderator)->getJson("/api/v1/traveler-verifications/{$verification->id}");

        $response->assertStatus(200);
    }

    // -----------------------------------------------------------------
    // private field protection — contact_phone
    // -----------------------------------------------------------------

    public function test_owner_never_sees_contact_phone_on_own_request(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $response = $this->asUser($owner)->getJson("/api/v1/traveler-verifications/{$verification->id}");

        $response->assertStatus(200);
        $this->assertArrayNotHasKey('contact_phone', $response->json('data'));
    }

    public function test_reviewer_sees_contact_phone_on_request_detail(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();
        $moderator = $this->makeModerator();

        $response = $this->asUser($moderator)->getJson("/api/v1/traveler-verifications/{$verification->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.contact_phone', $verification->contact_phone);
    }

    public function test_no_document_or_payment_fields_are_ever_exposed(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();
        $moderator = $this->makeModerator();

        $response = $this->asUser($moderator)->getJson("/api/v1/traveler-verifications/{$verification->id}");

        $data = $response->json('data');
        foreach (['passport', 'passport_number', 'id_document', 'ticket_file', 'file_path', 'payment', 'payment_reference'] as $forbiddenField) {
            $this->assertArrayNotHasKey($forbiddenField, $data);
        }
    }

    // -----------------------------------------------------------------
    // cancel()
    // -----------------------------------------------------------------

    public function test_owner_can_cancel_own_pending_request(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $response = $this->asUser($owner)->postJson("/api/v1/traveler-verifications/{$verification->id}/cancel");

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', TravelerVerification::STATUS_CANCELLED);
    }

    public function test_non_owner_regular_user_cannot_cancel_others_request(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $response = $this->asUser($other)->postJson("/api/v1/traveler-verifications/{$verification->id}/cancel");

        $response->assertStatus(403);
        $this->assertDatabaseHas('traveler_verifications', ['id' => $verification->id, 'status' => TravelerVerification::STATUS_PENDING]);
    }

    public function test_owner_cannot_cancel_already_rejected_request(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->rejected()->create();

        $response = $this->asUser($owner)->postJson("/api/v1/traveler-verifications/{$verification->id}/cancel");

        $response->assertJsonPath('success', false);
        $this->assertDatabaseHas('traveler_verifications', ['id' => $verification->id, 'status' => TravelerVerification::STATUS_REJECTED]);
    }

    public function test_reviewer_can_cancel_others_pending_request(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();
        $moderator = $this->makeModerator();

        $response = $this->asUser($moderator)->postJson("/api/v1/traveler-verifications/{$verification->id}/cancel");

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', TravelerVerification::STATUS_CANCELLED);
    }

    public function test_suspended_owner_cannot_cancel_own_request(): void
    {
        $owner = User::factory()->suspended()->create();
        $owner->assignRole('user');
        $verification = TravelerVerification::factory()->for($owner)->create();

        $response = $this->asUser($owner)->postJson("/api/v1/traveler-verifications/{$verification->id}/cancel");

        $response->assertStatus(403);
    }
}
