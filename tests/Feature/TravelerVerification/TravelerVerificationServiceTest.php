<?php

namespace Tests\Feature\TravelerVerification;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\TravelerVerificationService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 2 Slice 10A — coverage for TravelerVerificationService: the single
 * entry point for the register/approve/reject/cancel workflow (see the
 * service's own docblock).
 */
class TravelerVerificationServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): TravelerVerificationService
    {
        return app(TravelerVerificationService::class);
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
    // register()
    // -----------------------------------------------------------------

    public function test_register_always_starts_as_pending(): void
    {
        $verification = $this->service()->register($this->makeUser(), $this->baseData());

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->status);
    }

    public function test_register_sets_owner_to_actor_and_ignores_submitted_user_id(): void
    {
        $user = $this->makeUser();
        $other = User::factory()->create();

        $data = $this->baseData();
        $data['user_id'] = $other->id;

        $verification = $this->service()->register($user, $data);

        $this->assertSame($user->id, $verification->user_id);
    }

    public function test_register_ignores_administrative_fields_submitted_by_caller(): void
    {
        $user = $this->makeUser();

        $data = $this->baseData();
        $data['status'] = TravelerVerification::STATUS_APPROVED;
        $data['reviewed_by'] = $user->id;
        $data['rejection_reason'] = 'should not stick';

        $verification = $this->service()->register($user, $data);

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->status);
        $this->assertNull($verification->reviewed_by);
        $this->assertNull($verification->rejection_reason);
    }

    public function test_register_links_to_an_existing_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->create();

        $data = $this->baseData();
        $data['advertisement_id'] = $advertisement->id;

        $verification = $this->service()->register($user, $data);

        $this->assertSame($advertisement->id, $verification->advertisement_id);
    }

    public function test_register_without_advertisement_link_is_valid(): void
    {
        $verification = $this->service()->register($this->makeUser(), $this->baseData());

        $this->assertNull($verification->advertisement_id);
    }

    public function test_register_rejects_a_dangling_advertisement_reference(): void
    {
        $user = $this->makeUser();

        $data = $this->baseData();
        $data['advertisement_id'] = 999999;

        $this->expectException(RuntimeException::class);
        $this->service()->register($user, $data);
    }

    public function test_register_logs_an_audit_entry(): void
    {
        $user = $this->makeUser();
        $verification = $this->service()->register($user, $this->baseData());

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'traveler_verification.registered',
            'subject_id' => $verification->id,
        ]);
    }

    public function test_suspended_user_cannot_register(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->expectException(AuthorizationException::class);
        $this->service()->register($user, $this->baseData());
    }

    public function test_banned_user_cannot_register(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->expectException(AuthorizationException::class);
        $this->service()->register($user, $this->baseData());
    }

    /**
     * Mirrors AdvertisementServiceTest's equivalent guard test: without
     * guardActorIsActive() independently duplicating the isActive() check,
     * AppServiceProvider's global Gate::before would bypass `create` for a
     * banned super_admin, since `create` is not on the self-action-sensitive
     * exclusion list.
     */
    public function test_banned_super_admin_cannot_register_despite_global_gate_before_bypass(): void
    {
        $superAdmin = User::factory()->banned()->create();
        $superAdmin->assignRole('super_admin');

        $this->expectException(AuthorizationException::class);
        $this->service()->register($superAdmin, $this->baseData());
    }

    public function test_unverified_user_cannot_register(): void
    {
        $user = User::factory()->unverified()->create();
        $user->assignRole('user');

        $this->expectException(AuthorizationException::class);
        $this->service()->register($user, $this->baseData());
    }

    // -----------------------------------------------------------------
    // approve()
    // -----------------------------------------------------------------

    public function test_moderator_can_approve_a_pending_verification(): void
    {
        $verification = TravelerVerification::factory()->create();
        $moderator = $this->makeModerator();

        $approved = $this->service()->approve($moderator, $verification);

        $this->assertSame(TravelerVerification::STATUS_APPROVED, $approved->status);
        $this->assertSame($moderator->id, $approved->reviewed_by);
        $this->assertNotNull($approved->reviewed_at);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'traveler_verification.approved',
            'subject_id' => $verification->id,
        ]);
    }

    public function test_approve_fails_when_verification_is_not_pending(): void
    {
        $verification = TravelerVerification::factory()->approved()->create();
        $moderator = $this->makeModerator();

        $this->expectException(RuntimeException::class);
        $this->service()->approve($moderator, $verification);
    }

    public function test_moderator_without_permission_cannot_approve(): void
    {
        $verification = TravelerVerification::factory()->create();
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $this->expectException(AuthorizationException::class);
        $this->service()->approve($moderator, $verification);
    }

    // -----------------------------------------------------------------
    // reject()
    // -----------------------------------------------------------------

    public function test_moderator_can_reject_a_pending_verification_with_reason(): void
    {
        $verification = TravelerVerification::factory()->create();
        $moderator = $this->makeModerator();

        $rejected = $this->service()->reject($moderator, $verification, 'Invalid flight date');

        $this->assertSame(TravelerVerification::STATUS_REJECTED, $rejected->status);
        $this->assertSame('Invalid flight date', $rejected->rejection_reason);
        $this->assertSame($moderator->id, $rejected->reviewed_by);
    }

    public function test_reject_fails_when_verification_is_not_pending(): void
    {
        $verification = TravelerVerification::factory()->approved()->create();
        $moderator = $this->makeModerator();

        $this->expectException(RuntimeException::class);
        $this->service()->reject($moderator, $verification);
    }

    // -----------------------------------------------------------------
    // cancel()
    // -----------------------------------------------------------------

    public function test_owner_can_cancel_own_pending_verification(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $cancelled = $this->service()->cancel($owner, $verification);

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $cancelled->status);
        $this->assertNull($cancelled->reviewed_by);
    }

    public function test_owner_can_cancel_own_approved_verification(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->approved()->create();

        $cancelled = $this->service()->cancel($owner, $verification);

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $cancelled->status);
    }

    public function test_owner_cannot_cancel_already_rejected_verification(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->rejected()->create();

        $this->expectException(RuntimeException::class);
        $this->service()->cancel($owner, $verification);
    }

    public function test_non_owner_regular_user_cannot_cancel_others_verification(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->expectException(AuthorizationException::class);
        $this->service()->cancel($other, $verification);
    }

    public function test_staff_cancelling_others_verification_records_reviewer(): void
    {
        $owner = $this->makeUser();
        $verification = TravelerVerification::factory()->for($owner)->create();
        $moderator = $this->makeModerator();

        $cancelled = $this->service()->cancel($moderator, $verification);

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $cancelled->status);
        $this->assertSame($moderator->id, $cancelled->reviewed_by);
        $this->assertNotNull($cancelled->reviewed_at);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'traveler_verification.cancelled',
            'subject_id' => $verification->id,
        ]);
    }
}
