<?php

namespace Tests\Feature\CommercialAdvertisement;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementStatus;
use App\Enums\CommercialAdvertisementType;
use App\Exceptions\CommercialAdvertisement\CommercialAdvertisementException;
use App\Models\CommercialAdvertisement;
use App\Models\User;
use App\Services\CommercialAdvertisementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 18B — coverage for App\Services\CommercialAdvertisementService,
 * the write side of the Commercial Advertisement (sponsor placement)
 * domain. No Livewire/route/command exists yet to test (Phase 18C+).
 */
class CommercialAdvertisementServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): CommercialAdvertisementService
    {
        return app(CommercialAdvertisementService::class);
    }

    private function staffActor(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function validData(array $overrides = []): array
    {
        return array_merge([
            'type' => CommercialAdvertisementType::Text->value,
            'placement' => CommercialAdvertisementPlacement::HomeBanner->value,
            'title' => 'Sponsor placement title',
            'body' => 'Sponsor placement body.',
            'image_path' => null,
            'link_url' => 'https://example.com',
            'starts_at' => now()->toDateTimeString(),
            'ends_at' => now()->addDays(30)->toDateTimeString(),
            'rotation_weight' => 3,
        ], $overrides);
    }

    // -----------------------------------------------------------------
    // create()
    // -----------------------------------------------------------------

    public function test_staff_can_create_a_commercial_advertisement(): void
    {
        $actor = $this->staffActor();

        $ad = $this->service()->create($actor, $this->validData());

        $this->assertSame($actor->id, $ad->created_by);
        $this->assertSame(CommercialAdvertisementStatus::Active, $ad->status);
        $this->assertSame(CommercialAdvertisementType::Text, $ad->type);
        $this->assertSame(CommercialAdvertisementPlacement::HomeBanner, $ad->placement);
        $this->assertSame(3, $ad->rotation_weight);
    }

    public function test_create_defaults_rotation_weight_to_one_when_omitted(): void
    {
        $actor = $this->staffActor();
        $data = $this->validData();
        unset($data['rotation_weight']);

        $ad = $this->service()->create($actor, $data);

        $this->assertSame(1, $ad->rotation_weight);
    }

    public function test_non_staff_actor_cannot_create(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->expectException(AuthorizationException::class);

        $this->service()->create($user, $this->validData());
    }

    public function test_suspended_staff_actor_cannot_create(): void
    {
        $admin = User::factory()->suspended()->create();
        $admin->assignRole('admin');

        $this->expectException(AuthorizationException::class);

        $this->service()->create($admin, $this->validData());
    }

    public function test_create_rejects_missing_required_field(): void
    {
        $actor = $this->staffActor();
        $data = $this->validData();
        unset($data['title']);

        $this->expectException(CommercialAdvertisementException::class);

        try {
            $this->service()->create($actor, $data);
        } catch (CommercialAdvertisementException $exception) {
            $this->assertSame('invalid_data', $exception->reason);

            throw $exception;
        }
    }

    public function test_create_rejects_an_invalid_type_value(): void
    {
        $actor = $this->staffActor();

        $this->expectException(CommercialAdvertisementException::class);

        $this->service()->create($actor, $this->validData(['type' => 'not-a-real-type']));
    }

    public function test_create_rejects_an_invalid_placement_value(): void
    {
        $actor = $this->staffActor();

        $this->expectException(CommercialAdvertisementException::class);

        $this->service()->create($actor, $this->validData(['placement' => 'not-a-real-placement']));
    }

    public function test_create_rejects_ends_at_before_starts_at(): void
    {
        $actor = $this->staffActor();

        $this->expectException(CommercialAdvertisementException::class);

        $this->service()->create($actor, $this->validData([
            'starts_at' => now()->addDays(10)->toDateTimeString(),
            'ends_at' => now()->toDateTimeString(),
        ]));
    }

    // -----------------------------------------------------------------
    // update()
    // -----------------------------------------------------------------

    public function test_staff_can_update_a_commercial_advertisement(): void
    {
        $actor = $this->staffActor();
        $ad = CommercialAdvertisement::factory()->create();

        $updated = $this->service()->update($actor, $ad, $this->validData(['title' => 'Updated title']));

        $this->assertSame('Updated title', $updated->fresh()->title);
    }

    public function test_non_staff_actor_cannot_update(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $ad = CommercialAdvertisement::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->update($user, $ad, $this->validData());
    }

    public function test_update_rejects_invalid_data(): void
    {
        $actor = $this->staffActor();
        $ad = CommercialAdvertisement::factory()->create();

        $this->expectException(CommercialAdvertisementException::class);

        $this->service()->update($actor, $ad, $this->validData(['link_url' => 'not-a-url']));
    }

    // -----------------------------------------------------------------
    // pause() / resume()
    // -----------------------------------------------------------------

    public function test_staff_can_pause_an_active_commercial_advertisement(): void
    {
        $actor = $this->staffActor();
        $ad = CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active]);

        $paused = $this->service()->pause($actor, $ad);

        $this->assertSame(CommercialAdvertisementStatus::Paused, $paused->status);
    }

    public function test_pausing_an_already_paused_commercial_advertisement_throws(): void
    {
        $actor = $this->staffActor();
        $ad = CommercialAdvertisement::factory()->paused()->create();

        $this->expectException(CommercialAdvertisementException::class);

        try {
            $this->service()->pause($actor, $ad);
        } catch (CommercialAdvertisementException $exception) {
            $this->assertSame('not_active', $exception->reason);

            throw $exception;
        }
    }

    public function test_pausing_an_expired_commercial_advertisement_throws(): void
    {
        $actor = $this->staffActor();
        $ad = CommercialAdvertisement::factory()->expired()->create();

        $this->expectException(CommercialAdvertisementException::class);

        $this->service()->pause($actor, $ad);
    }

    public function test_staff_can_resume_a_paused_commercial_advertisement(): void
    {
        $actor = $this->staffActor();
        $ad = CommercialAdvertisement::factory()->paused()->create();

        $resumed = $this->service()->resume($actor, $ad);

        $this->assertSame(CommercialAdvertisementStatus::Active, $resumed->status);
    }

    public function test_resuming_an_active_commercial_advertisement_throws(): void
    {
        $actor = $this->staffActor();
        $ad = CommercialAdvertisement::factory()->create(['status' => CommercialAdvertisementStatus::Active]);

        $this->expectException(CommercialAdvertisementException::class);

        $this->service()->resume($actor, $ad);
    }

    public function test_resuming_an_expired_commercial_advertisement_never_resurrects_it(): void
    {
        $actor = $this->staffActor();
        $ad = CommercialAdvertisement::factory()->expired()->create();

        $this->expectException(CommercialAdvertisementException::class);

        try {
            $this->service()->resume($actor, $ad);
        } catch (CommercialAdvertisementException $exception) {
            $this->assertSame('not_paused', $exception->reason);
            $this->assertSame(CommercialAdvertisementStatus::Expired, $ad->fresh()->status);

            throw $exception;
        }
    }

    public function test_non_staff_actor_cannot_pause(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');
        $ad = CommercialAdvertisement::factory()->create();

        $this->expectException(AuthorizationException::class);

        $this->service()->pause($user, $ad);
    }

    // -----------------------------------------------------------------
    // expireDueForSystemSweep()
    // -----------------------------------------------------------------

    public function test_expire_due_for_system_sweep_transitions_a_past_due_active_row(): void
    {
        $ad = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'starts_at' => now()->subDays(40),
            'ends_at' => now()->subDay(),
        ]);

        $result = $this->service()->expireDueForSystemSweep($ad);

        $this->assertNotNull($result);
        $this->assertSame(CommercialAdvertisementStatus::Expired, $result->status);
    }

    public function test_expire_due_for_system_sweep_ignores_a_still_active_row(): void
    {
        $ad = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'ends_at' => now()->addDays(10),
        ]);

        $result = $this->service()->expireDueForSystemSweep($ad);

        $this->assertNull($result);
        $this->assertSame(CommercialAdvertisementStatus::Active, $ad->fresh()->status);
    }

    public function test_expire_due_for_system_sweep_ignores_an_already_paused_row_even_if_past_due(): void
    {
        $ad = CommercialAdvertisement::factory()->paused()->create([
            'starts_at' => now()->subDays(40),
            'ends_at' => now()->subDay(),
        ]);

        $result = $this->service()->expireDueForSystemSweep($ad);

        $this->assertNull($result);
        $this->assertSame(CommercialAdvertisementStatus::Paused, $ad->fresh()->status);
    }

    public function test_expire_due_for_system_sweep_writes_no_actor_audit_entry(): void
    {
        $ad = CommercialAdvertisement::factory()->create([
            'status' => CommercialAdvertisementStatus::Active,
            'ends_at' => now()->subDay(),
        ]);

        $this->service()->expireDueForSystemSweep($ad);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'commercial_advertisement.auto_expired',
            'subject_id' => $ad->id,
            'actor_user_id' => null,
        ]);
    }
}
