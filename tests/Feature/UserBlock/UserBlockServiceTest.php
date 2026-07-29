<?php

namespace Tests\Feature\UserBlock;

use App\Enums\ContactRequestStatus;
use App\Enums\UserBlockStatus;
use App\Exceptions\UserBlock\UserBlockException;
use App\Models\AdminAuditLog;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Setting;
use App\Models\User;
use App\Models\UserBlock;
use App\Policies\UserBlockPolicy;
use App\Services\InteractionService;
use App\Services\UserBlockService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 15B-A — coverage for App\Services\UserBlockService::block()/
 * unblock()/isBlocked() and the inline pending-ContactRequest cancellation
 * block() performs. No user-facing UI exists yet.
 */
class UserBlockServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): UserBlockService
    {
        return app(UserBlockService::class);
    }

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    // -----------------------------------------------------------------
    // Block creation
    // -----------------------------------------------------------------

    public function test_active_user_can_block_another_user(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();

        $block = $this->service()->block($blocker, $target);

        $this->assertSame($blocker->id, $block->blocker_id);
        $this->assertSame($target->id, $block->blocked_id);
        $this->assertSame(UserBlockStatus::Active, $block->status);
        $this->assertNotNull($block->blocked_at);
    }

    public function test_suspended_user_cannot_block(): void
    {
        $blocker = User::factory()->suspended()->create();
        $target = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->block($blocker, $target);
    }

    // -----------------------------------------------------------------
    // Self-block rejection
    // -----------------------------------------------------------------

    public function test_user_cannot_block_themselves(): void
    {
        $user = $this->activeUser();

        $this->expectException(AuthorizationException::class);

        $this->service()->block($user, $user);
    }

    public function test_policy_directly_denies_self_block(): void
    {
        $user = $this->activeUser();

        $this->assertFalse((new UserBlockPolicy)->block($user, $user));
    }

    // -----------------------------------------------------------------
    // Duplicate block idempotency
    // -----------------------------------------------------------------

    public function test_blocking_the_same_user_twice_is_idempotent(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();

        $first = $this->service()->block($blocker, $target);
        $second = $this->service()->block($blocker, $target);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(1, UserBlock::where('blocker_id', $blocker->id)->where('blocked_id', $target->id)->count());
    }

    public function test_repeated_block_does_not_write_a_duplicate_audit_log_entry(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();

        $this->service()->block($blocker, $target);
        $this->service()->block($blocker, $target);

        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'user_block.created')
                ->where('subject_id', UserBlock::first()->id)
                ->count()
        );
    }

    public function test_duplicate_active_blocks_are_prevented_by_a_database_unique_constraint(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $this->service()->block($blocker, $target);

        $this->expectException(QueryException::class);

        UserBlock::query()->insert([
            'blocker_id' => $blocker->id,
            'blocked_id' => $target->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // -----------------------------------------------------------------
    // Unblock
    // -----------------------------------------------------------------

    public function test_blocker_can_unblock(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $this->service()->block($blocker, $target);

        $unblocked = $this->service()->unblock($blocker, $target);

        $this->assertSame(UserBlockStatus::Lifted, $unblocked->status);
        $this->assertNotNull($unblocked->unblocked_at);
    }

    public function test_unblocking_with_no_prior_block_is_rejected(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();

        try {
            $this->service()->unblock($blocker, $target);
            $this->fail('Expected UserBlockException was not thrown.');
        } catch (UserBlockException $e) {
            $this->assertSame('not_blocked', $e->reason);
        }
    }

    public function test_repeated_unblock_is_a_safe_idempotent_no_op(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $this->service()->block($blocker, $target);
        $first = $this->service()->unblock($blocker, $target);

        $second = $this->service()->unblock($blocker, $target);

        $this->assertSame($first->id, $second->id);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'user_block.lifted')->where('subject_id', $first->id)->count()
        );
    }

    public function test_re_blocking_after_unblock_reactivates_the_same_row(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $original = $this->service()->block($blocker, $target);
        $this->service()->unblock($blocker, $target);

        $reactivated = $this->service()->block($blocker, $target);

        $this->assertSame($original->id, $reactivated->id);
        $this->assertSame(UserBlockStatus::Active, $reactivated->status);
        $this->assertNull($reactivated->unblocked_at);
        $this->assertSame(1, UserBlock::where('blocker_id', $blocker->id)->where('blocked_id', $target->id)->count());
    }

    public function test_only_the_blocker_can_unblock(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $this->service()->block($blocker, $target);

        try {
            $this->service()->unblock($target, $blocker);
            $this->fail('Expected UserBlockException was not thrown.');
        } catch (UserBlockException $e) {
            $this->assertSame('not_blocked', $e->reason);
        }
    }

    // -----------------------------------------------------------------
    // isBlocked() — bidirectional
    // -----------------------------------------------------------------

    public function test_is_blocked_is_true_from_either_direction(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $this->service()->block($blocker, $target);

        $this->assertTrue($this->service()->isBlocked($blocker, $target));
        $this->assertTrue($this->service()->isBlocked($target, $blocker));
    }

    public function test_is_blocked_is_false_for_unrelated_users(): void
    {
        $a = $this->activeUser();
        $b = $this->activeUser();

        $this->assertFalse($this->service()->isBlocked($a, $b));
    }

    public function test_is_blocked_is_false_after_unblock(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $this->service()->block($blocker, $target);
        $this->service()->unblock($blocker, $target);

        $this->assertFalse($this->service()->isBlocked($blocker, $target));
        $this->assertFalse($this->service()->isBlocked($target, $blocker));
    }

    // -----------------------------------------------------------------
    // Pending ContactRequest handling on block creation
    // -----------------------------------------------------------------

    public function test_block_cancels_a_pending_contact_request_from_blocker_to_target(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $contactRequest = ContactRequest::factory()->create([
            'requester_id' => $blocker->id,
            'owner_id' => $target->id,
        ]);

        $this->service()->block($blocker, $target);

        $this->assertSame(ContactRequestStatus::Cancelled, $contactRequest->fresh()->status);
        $this->assertNotNull($contactRequest->fresh()->cancelled_at);
    }

    public function test_block_cancels_a_pending_contact_request_from_target_to_blocker(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $contactRequest = ContactRequest::factory()->create([
            'requester_id' => $target->id,
            'owner_id' => $blocker->id,
        ]);

        $this->service()->block($blocker, $target);

        $this->assertSame(ContactRequestStatus::Cancelled, $contactRequest->fresh()->status);
    }

    public function test_block_cancels_all_pending_contact_requests_between_the_pair(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $requestFromBlocker = ContactRequest::factory()->create(['requester_id' => $blocker->id, 'owner_id' => $target->id]);
        $requestFromTarget = ContactRequest::factory()->create(['requester_id' => $target->id, 'owner_id' => $blocker->id]);

        $this->service()->block($blocker, $target);

        $this->assertSame(ContactRequestStatus::Cancelled, $requestFromBlocker->fresh()->status);
        $this->assertSame(ContactRequestStatus::Cancelled, $requestFromTarget->fresh()->status);
    }

    public function test_block_does_not_cancel_pending_contact_requests_with_unrelated_users(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $unrelated = $this->activeUser();
        $unrelatedRequest = ContactRequest::factory()->create(['requester_id' => $blocker->id, 'owner_id' => $unrelated->id]);

        $this->service()->block($blocker, $target);

        $this->assertSame(ContactRequestStatus::Pending, $unrelatedRequest->fresh()->status);
    }

    public function test_block_cancellation_audit_log_actor_is_the_blocker(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $contactRequest = ContactRequest::factory()->create(['requester_id' => $blocker->id, 'owner_id' => $target->id]);

        $this->service()->block($blocker, $target);

        $log = AdminAuditLog::where('action', 'contact_request.cancelled_due_to_block')
            ->where('subject_id', $contactRequest->id)
            ->firstOrFail();

        $this->assertSame($blocker->id, $log->actor_user_id);
    }

    // -----------------------------------------------------------------
    // Accepted ContactRequest / Interaction preservation
    // -----------------------------------------------------------------

    public function test_block_does_not_touch_an_accepted_contact_request(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $accepted = ContactRequest::factory()->accepted()->create([
            'requester_id' => $blocker->id,
            'owner_id' => $target->id,
        ]);

        $this->service()->block($blocker, $target);

        $this->assertSame(ContactRequestStatus::Accepted, $accepted->fresh()->status);
    }

    public function test_block_does_not_touch_an_existing_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);

        $this->service()->block($owner, $requester);

        $this->assertNull($interaction->fresh()->cancelled_at);
        $this->assertTrue($interaction->fresh()->isActive());
    }

    public function test_interaction_confirm_still_works_after_a_block_between_the_participants(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);
        $this->service()->block($owner, $requester);

        $confirmed = app(InteractionService::class)->confirm($owner, $interaction);

        $this->assertNotNull($confirmed->owner_confirmed_at);
    }

    public function test_interaction_dispute_still_works_after_a_block_between_the_participants(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);
        $this->service()->block($owner, $requester);
        app(InteractionService::class)->confirm($owner, $interaction);

        $disputed = app(InteractionService::class)->dispute($requester, $interaction->fresh(), 'Disputing despite an active block.');

        $this->assertTrue($disputed->isDisputed());
    }

    // -----------------------------------------------------------------
    // Transaction / atomicity
    // -----------------------------------------------------------------

    public function test_block_and_pending_request_cancellation_are_atomic(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $contactRequest = ContactRequest::factory()->create(['requester_id' => $blocker->id, 'owner_id' => $target->id]);

        $this->service()->block($blocker, $target);

        $this->assertTrue(UserBlock::where('blocker_id', $blocker->id)->where('blocked_id', $target->id)->exists());
        $this->assertSame(ContactRequestStatus::Cancelled, $contactRequest->fresh()->status);
    }

    public function test_blocking_a_deleted_target_does_not_create_a_block(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $target->delete();

        try {
            $this->service()->block($blocker, $target);
            $this->fail('Expected UserBlockException was not thrown.');
        } catch (UserBlockException $e) {
            $this->assertSame('target_not_found', $e->reason);
        }

        $this->assertSame(0, UserBlock::count());
    }

    // -----------------------------------------------------------------
    // Audit log
    // -----------------------------------------------------------------

    public function test_audit_log_is_written_for_block_creation(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();

        $block = $this->service()->block($blocker, $target);

        $log = AdminAuditLog::where('action', 'user_block.created')
            ->where('subject_id', $block->id)
            ->firstOrFail();

        $this->assertSame($blocker->id, $log->actor_user_id);
        $this->assertSame(UserBlock::class, $log->subject_type);
    }

    public function test_audit_log_is_written_for_unblock(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $block = $this->service()->block($blocker, $target);

        $this->service()->unblock($blocker, $target);

        $log = AdminAuditLog::where('action', 'user_block.lifted')
            ->where('subject_id', $block->id)
            ->firstOrFail();

        $this->assertSame($blocker->id, $log->actor_user_id);
    }

    // -----------------------------------------------------------------
    // Privacy
    // -----------------------------------------------------------------

    public function test_no_phone_or_telegram_information_is_persisted_or_returned(): void
    {
        $blocker = $this->activeUser();
        $target = $this->activeUser();
        $target->phone = '+16045550199';
        $target->telegram_username = 'target_telegram';
        $target->save();

        $block = $this->service()->block($blocker, $target);

        $columns = array_keys($block->getAttributes());
        $this->assertNotContains('phone', $columns);
        $this->assertNotContains('phone_encrypted', $columns);
        $this->assertNotContains('telegram_username', $columns);
    }

    public function test_audit_log_never_contains_phone_or_telegram_information(): void
    {
        $blocker = $this->activeUser();
        $blocker->phone = '+16045550199';
        $blocker->save();
        $target = $this->activeUser();

        $this->service()->block($blocker, $target);

        $log = AdminAuditLog::where('action', 'user_block.created')->firstOrFail();
        $this->assertStringNotContainsString('+16045550199', json_encode($log->after_json));
    }

    // -----------------------------------------------------------------
    // Maintenance mode
    // -----------------------------------------------------------------

    /**
     * Same precedent as App\Services\ContactRequestService/
     * InteractionService — maintenance mode is enforced only at the
     * Livewire/route/middleware layer, never inside a Service. This Phase
     * ships no UI, so calling UserBlockService directly is unaffected.
     */
    public function test_block_is_not_blocked_by_maintenance_mode(): void
    {
        Setting::set('maintenance_mode', true);

        $blocker = $this->activeUser();
        $target = $this->activeUser();

        $block = $this->service()->block($blocker, $target);

        $this->assertInstanceOf(UserBlock::class, $block);
    }
}
