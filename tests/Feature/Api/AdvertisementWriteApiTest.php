<?php

namespace Tests\Feature\Api;

use App\Models\Advertisement;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 2 Slice 4 — پوشش نوشتن آگهی از طریق API (store/update). این
 * Controller فقط یک Wrapper نازک روی AdvertisementService است (رجوع به
 * docblock آن)؛ این تست تمرکزش روی سیم‌کشی HTTP (Auth، Middleware،
 * Validation، ساختار پاسخ) است، نه تکرار پوشش کامل قوانین کسب‌وکار که
 * قبلاً در tests/Feature/Advertisement/AdvertisementServiceTest.php (Slice 2)
 * انجام شده.
 */
class AdvertisementWriteApiTest extends TestCase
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

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function baseData(string $type): array
    {
        return [
            'type' => $type,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'travel_date' => now()->addDays(10)->toDateString(),
            'title' => 'Test ad',
            'description' => 'Test description',
            'price' => 50,
            'currency' => 'CAD',
        ];
    }

    // -----------------------------------------------------------------
    // store()
    // -----------------------------------------------------------------

    public function test_authenticated_user_can_create_cargo_advertisement_which_publishes_immediately(): void
    {
        $user = $this->makeUser();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->postJson('/api/v1/advertisements', $this->baseData(Advertisement::TYPE_CARGO));

        $response->assertStatus(201);
        $response->assertJsonPath('data.status', Advertisement::STATUS_PUBLISHED);
        $response->assertJsonPath('data.owner.id', $user->id);
        $this->assertDatabaseHas('advertisements', ['user_id' => $user->id, 'status' => Advertisement::STATUS_PUBLISHED]);
    }

    public function test_authenticated_user_can_create_traveler_advertisement_which_starts_pending_review(): void
    {
        $user = $this->makeUser();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->postJson('/api/v1/advertisements', $this->baseData(Advertisement::TYPE_TRAVELER));

        $response->assertStatus(201);
        $response->assertJsonPath('data.status', Advertisement::STATUS_PENDING_REVIEW);
    }

    public function test_create_ignores_submitted_user_id_and_uses_authenticated_actor(): void
    {
        $user = $this->makeUser();
        $other = User::factory()->create();

        $data = $this->baseData(Advertisement::TYPE_CARGO);
        $data['user_id'] = $other->id;

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->postJson('/api/v1/advertisements', $data);

        $response->assertStatus(201);
        $response->assertJsonPath('data.owner.id', $user->id);
    }

    public function test_unauthenticated_request_cannot_create_advertisement(): void
    {
        $response = $this->postJson('/api/v1/advertisements', $this->baseData(Advertisement::TYPE_CARGO));

        $response->assertStatus(401);
    }

    public function test_unverified_user_cannot_create_advertisement(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->postJson('/api/v1/advertisements', $this->baseData(Advertisement::TYPE_CARGO));

        $response->assertStatus(403);
    }

    public function test_suspended_user_cannot_create_advertisement(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->postJson('/api/v1/advertisements', $this->baseData(Advertisement::TYPE_CARGO));

        $response->assertStatus(403);
    }

    public function test_banned_user_cannot_create_advertisement(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->postJson('/api/v1/advertisements', $this->baseData(Advertisement::TYPE_CARGO));

        $response->assertStatus(403);
    }

    public function test_create_requires_title_and_valid_type(): void
    {
        $user = $this->makeUser();

        $data = $this->baseData(Advertisement::TYPE_CARGO);
        unset($data['title']);

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->postJson('/api/v1/advertisements', $data);

        $response->assertStatus(422);
        $response->assertJsonPath('success', false);
    }

    public function test_create_rejects_invalid_type(): void
    {
        $user = $this->makeUser();

        $data = $this->baseData(Advertisement::TYPE_CARGO);
        $data['type'] = 'not_a_real_type';

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->postJson('/api/v1/advertisements', $data);

        $response->assertStatus(422);
    }

    // -----------------------------------------------------------------
    // update()
    // -----------------------------------------------------------------

    public function test_owner_can_update_own_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->for($user)->cargo()->published()->create();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->patchJson("/api/v1/advertisements/{$advertisement->id}", ['title' => 'Updated title']);

        $response->assertStatus(200);
        $response->assertJsonPath('data.title', 'Updated title');
    }

    public function test_non_owner_regular_user_cannot_update(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($other))
            ->patchJson("/api/v1/advertisements/{$advertisement->id}", ['title' => 'Hacked title']);

        $response->assertStatus(403);
        $this->assertDatabaseMissing('advertisements', ['id' => $advertisement->id, 'title' => 'Hacked title']);
    }

    public function test_admin_can_update_others_advertisement(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->for($owner)->cargo()->published()->create();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($admin))
            ->patchJson("/api/v1/advertisements/{$advertisement->id}", ['title' => 'Admin edited']);

        $response->assertStatus(200);
        $response->assertJsonPath('data.title', 'Admin edited');
    }

    public function test_update_ignores_status_and_approved_by_submitted_by_caller(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->for($user)->cargo()->published()->create();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->patchJson("/api/v1/advertisements/{$advertisement->id}", [
                'title' => 'Legit change',
                'status' => Advertisement::STATUS_ARCHIVED,
                'approved_by' => $user->id,
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('data.title', 'Legit change');
        $response->assertJsonPath('data.status', Advertisement::STATUS_PUBLISHED);
    }

    public function test_editing_material_field_on_published_traveler_ad_returns_to_pending_review(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->for($user)->traveler()->published()->create();

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->patchJson("/api/v1/advertisements/{$advertisement->id}", ['title' => 'Updated traveler title']);

        $response->assertStatus(200);
        $response->assertJsonPath('data.status', Advertisement::STATUS_PENDING_REVIEW);
    }

    public function test_update_can_target_a_non_public_advertisement_owned_by_actor(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->for($user)->traveler()->create(); // pending_review

        $response = $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->patchJson("/api/v1/advertisements/{$advertisement->id}", ['title' => 'Still pending update']);

        $response->assertStatus(200);
        $response->assertJsonPath('data.title', 'Still pending update');
    }

    public function test_unauthenticated_request_cannot_update_advertisement(): void
    {
        $advertisement = Advertisement::factory()->published()->create();

        $response = $this->patchJson("/api/v1/advertisements/{$advertisement->id}", ['title' => 'x']);

        $response->assertStatus(401);
    }
}
