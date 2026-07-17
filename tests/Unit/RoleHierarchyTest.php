<?php

namespace Tests\Unit;

use App\Support\RoleHierarchy;
use PHPUnit\Framework\TestCase;

/**
 * تست خالص منطق RoleHierarchy، بدون نیاز به Database یا بوت کامل فریم‌ورک.
 * Revision 2: canGrant دیگر هرگز اجازه اعطای نقش «owner» را نمی‌دهد، حتی
 * توسط خود Owner (رفع اشکال گزارش‌شده در بازبینی مستقل).
 * وضعیت اجرا: Not Executed — رجوع به TEST_PLAN.md.
 */
class RoleHierarchyTest extends TestCase
{
    public function test_owner_can_grant_any_non_owner_role(): void
    {
        $this->assertTrue(RoleHierarchy::canGrant(['owner'], 'super_admin'));
        $this->assertTrue(RoleHierarchy::canGrant(['owner'], 'admin'));
        $this->assertTrue(RoleHierarchy::canGrant(['owner'], 'user'));
    }

    public function test_owner_role_can_never_be_granted_through_canGrant(): void
    {
        $this->assertFalse(RoleHierarchy::canGrant(['owner'], 'owner'));
        $this->assertFalse(RoleHierarchy::canGrant(['super_admin'], 'owner'));
    }

    public function test_admin_cannot_grant_equal_or_higher_rank(): void
    {
        $this->assertFalse(RoleHierarchy::canGrant(['admin'], 'super_admin'));
        $this->assertFalse(RoleHierarchy::canGrant(['admin'], 'admin'));
    }

    public function test_admin_can_grant_lower_rank(): void
    {
        $this->assertTrue(RoleHierarchy::canGrant(['admin'], 'moderator'));
        $this->assertTrue(RoleHierarchy::canGrant(['admin'], 'user'));
    }

    public function test_empty_actor_roles_cannot_grant_anything(): void
    {
        $this->assertFalse(RoleHierarchy::canGrant([], 'user'));
    }

    public function test_is_staff_role_detection(): void
    {
        $this->assertTrue(RoleHierarchy::isStaffRole('moderator'));
        $this->assertFalse(RoleHierarchy::isStaffRole('user'));
    }

    public function test_actor_can_act_on_lower_rank_target(): void
    {
        $this->assertTrue(RoleHierarchy::actorCanActOn(['admin'], ['moderator']));
        $this->assertTrue(RoleHierarchy::actorCanActOn(['admin'], []));
    }

    public function test_actor_cannot_act_on_equal_or_higher_rank_target(): void
    {
        $this->assertFalse(RoleHierarchy::actorCanActOn(['admin'], ['admin']));
        $this->assertFalse(RoleHierarchy::actorCanActOn(['moderator'], ['admin']));
    }

    public function test_only_owner_can_act_on_owner(): void
    {
        $this->assertFalse(RoleHierarchy::actorCanActOn(['super_admin'], ['owner']));
        $this->assertTrue(RoleHierarchy::actorCanActOn(['owner'], ['owner']));
    }
}
