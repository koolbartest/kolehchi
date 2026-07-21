<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\TravelerVerificationReview;
use App\Models\TravelerVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 2 Slice 10B-2 — coverage for the reviewer-only detail/action page.
 * This Component has no ownership/transition rule of its own (see its
 * docblock) — this test focuses on UI wiring and the security boundaries:
 * that an owner can never reach this page even for their own record, that
 * contact_phone only ever renders here (never for an owner), and that
 * every action still passes through TravelerVerificationService untouched.
 */
class TravelerVerificationReviewUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeModerator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('approve-traveler-verifications');

        return $moderator;
    }

    private function makeModeratorWithoutPermission(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        return $moderator;
    }

    private function makeOwner(): User
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');

        return $owner;
    }

    // -----------------------------------------------------------------
    // دسترسی
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $verification = TravelerVerification::factory()->create();

        $this->get("/admin/traveler-verifications/{$verification->id}")->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = $this->makeOwner();
        $verification = TravelerVerification::factory()->create();

        $this->actingAs($user)->get("/admin/traveler-verifications/{$verification->id}")->assertForbidden();
    }

    /**
     * The core security requirement of this slice: an owner passes
     * TravelerVerificationPolicy::view() on their own record (owner OR
     * canModerate), but this page authorizes on the class-level
     * `viewAnyStatus` ability instead — an owner must never reach their
     * own request's reviewer page.
     */
    public function test_owner_cannot_access_the_reviewer_detail_page_for_their_own_request(): void
    {
        $owner = $this->makeOwner();
        $verification = TravelerVerification::factory()->for($owner)->create();

        $this->actingAs($owner)->get("/admin/traveler-verifications/{$verification->id}")->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();
        $verification = TravelerVerification::factory()->create();

        $this->actingAs($moderator)->get("/admin/traveler-verifications/{$verification->id}")->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        $this->actingAs($moderator)->get("/admin/traveler-verifications/{$verification->id}")->assertOk();
    }

    // -----------------------------------------------------------------
    // فیلد محرمانه — contact_phone فقط برای بازبین
    // -----------------------------------------------------------------

    public function test_reviewer_sees_contact_phone_on_detail_page(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create(['contact_phone' => '+16045550199']);

        $response = $this->actingAs($moderator)->get("/admin/traveler-verifications/{$verification->id}");

        $response->assertOk();
        $response->assertSee('+16045550199');
    }

    // -----------------------------------------------------------------
    // عملیات — رفتار TravelerVerificationService بدون تغییر
    // -----------------------------------------------------------------

    public function test_moderator_can_approve_a_pending_request(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
            ->call('approve');

        $fresh = $verification->fresh();
        $this->assertSame(TravelerVerification::STATUS_APPROVED, $fresh->status);
        $this->assertSame($moderator->id, $fresh->reviewed_by);
    }

    public function test_reject_without_reason_fails_validation_and_does_not_change_status(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
            ->call('reject')
            ->assertHasErrors(['rejectReason' => 'required']);

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
    }

    public function test_moderator_can_reject_a_pending_request_with_reason(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
            ->set('rejectReason', 'Flight date does not match advertisement')
            ->call('reject')
            ->assertHasNoErrors();

        $fresh = $verification->fresh();
        $this->assertSame(TravelerVerification::STATUS_REJECTED, $fresh->status);
        $this->assertSame('Flight date does not match advertisement', $fresh->rejection_reason);
    }

    public function test_moderator_can_expire_an_approved_request(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->approved()->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
            ->call('expire');

        $this->assertSame(TravelerVerification::STATUS_EXPIRED, $verification->fresh()->status);
    }

    public function test_moderator_can_cancel_a_pending_request(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
            ->call('cancel');

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $verification->fresh()->status);
    }

    public function test_moderator_can_cancel_an_approved_request(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->approved()->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
            ->call('cancel');

        $this->assertSame(TravelerVerification::STATUS_CANCELLED, $verification->fresh()->status);
    }

    // -----------------------------------------------------------------
    // انتقال نامعتبر — رفتار TravelerVerificationService بدون تغییر
    // -----------------------------------------------------------------

    public function test_approving_an_already_approved_request_is_still_rejected_by_the_service(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->approved()->create();

        try {
            Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
                ->call('approve');
            $this->fail('Expected a RuntimeException for an invalid approve transition.');
        } catch (RuntimeException) {
            // انتظار می‌رود — همان قید موجود TravelerVerificationService::approve().
        }

        $this->assertSame(TravelerVerification::STATUS_APPROVED, $verification->fresh()->status);
    }

    public function test_expiring_a_pending_request_is_still_rejected_by_the_service(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        try {
            Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
                ->call('expire');
            $this->fail('Expected a RuntimeException for an invalid expire transition.');
        } catch (RuntimeException) {
            // انتظار می‌رود — همان قید موجود TravelerVerificationService::expire().
        }

        $this->assertSame(TravelerVerification::STATUS_PENDING, $verification->fresh()->status);
    }

    public function test_cancelling_an_already_rejected_request_is_still_rejected_by_the_service(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->rejected()->create();

        try {
            Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
                ->call('cancel');
            $this->fail('Expected a RuntimeException for an invalid cancel transition.');
        } catch (RuntimeException) {
            // انتظار می‌رود — همان قید موجود TravelerVerificationService::cancel().
        }

        $this->assertSame(TravelerVerification::STATUS_REJECTED, $verification->fresh()->status);
    }

    // -----------------------------------------------------------------
    // Audit Log — بدون تغییر در گردش‌کار مرکزی موجود
    // -----------------------------------------------------------------

    public function test_audit_log_entry_is_created_for_approve(): void
    {
        $moderator = $this->makeModerator();
        $verification = TravelerVerification::factory()->create();

        Livewire::actingAs($moderator)->test(TravelerVerificationReview::class, ['travelerVerification' => $verification])
            ->call('approve');

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'traveler_verification.approved',
            'subject_id' => $verification->id,
        ]);
    }

    // -----------------------------------------------------------------
    // نمایش جزئیات — فیلدهای موردنیاز
    // -----------------------------------------------------------------

    public function test_detail_page_shows_owner_linked_advertisement_and_rejection_reason(): void
    {
        $moderator = $this->makeModerator();
        $owner = User::factory()->create(['name' => 'Jane Traveler']);
        $verification = TravelerVerification::factory()->for($owner)->rejected()->create([
            'rejection_reason' => 'Missing flight confirmation',
        ]);

        $response = $this->actingAs($moderator)->get("/admin/traveler-verifications/{$verification->id}");

        $response->assertOk();
        $response->assertSee('Jane Traveler');
        $response->assertSee('Missing flight confirmation');
    }

    // -----------------------------------------------------------------
    // معماری — بدون تغییر مستقیم مدل، بدون تکرار قانون کسب‌وکار
    // -----------------------------------------------------------------

    public function test_review_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/TravelerVerificationReview.php'));

        $this->assertStringNotContainsString('TravelerVerification::create(', $source);
        $this->assertStringNotContainsString('new TravelerVerification(', $source);
        $this->assertStringNotContainsString('$this->verification->save(', $source);
        $this->assertStringNotContainsString('$this->verification->update(', $source);
        $this->assertStringNotContainsString('->status =', $source);
        $this->assertStringNotContainsString('->reviewed_by =', $source);

        $this->assertStringContainsString('TravelerVerificationService::class)->approve(', $source);
        $this->assertStringContainsString('TravelerVerificationService::class)->reject(', $source);
        $this->assertStringContainsString('TravelerVerificationService::class)->expire(', $source);
        $this->assertStringContainsString('TravelerVerificationService::class)->cancel(', $source);
    }
}
