<?php

namespace Tests\Feature\Advertisement;

use App\Exceptions\Advertisement\AdvertisementEligibilityException;
use App\Jobs\PublishAdvertisementToTelegramJob;
use App\Jobs\RetractAdvertisementTelegramPublicationsJob;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\AdvertisementTelegramPublication;
use App\Models\Setting;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\AdvertisementService;
use Carbon\CarbonImmutable;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 2 Slice 2 — پوشش AdvertisementService: تک نقطه مرکزی گردش‌کار
 * (ثبت/ویرایش/بازبینی مدیریتی) که وب، API آینده و تلگرام آینده همه باید
 * از آن عبور کنند (رجوع به docblock خود کلاس).
 */
class AdvertisementServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function service(): AdvertisementService
    {
        return app(AdvertisementService::class);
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
            'meta_json' => [],
        ];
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

    private function sentPublication(Advertisement $advertisement, array $overrides = []): AdvertisementTelegramPublication
    {
        return AdvertisementTelegramPublication::create($overrides + [
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 4531,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);
    }

    // -----------------------------------------------------------------
    // ثبت آگهی: وضعیت اولیه بر اساس نوع
    // -----------------------------------------------------------------

    public function test_cargo_advertisement_publishes_immediately(): void
    {
        $advertisement = $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_CARGO));

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);
        $this->assertNotNull($advertisement->published_at);
    }

    public function test_companion_advertisement_publishes_immediately(): void
    {
        $advertisement = $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_COMPANION));

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);
        $this->assertNotNull($advertisement->published_at);
    }

    public function test_traveler_advertisement_starts_pending_review(): void
    {
        $advertisement = $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_TRAVELER));

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->status);
        $this->assertNull($advertisement->published_at);
    }

    public function test_create_sets_owner_to_actor_and_ignores_submitted_user_id(): void
    {
        $user = $this->makeUser();
        $other = User::factory()->create();

        $data = $this->baseData(Advertisement::TYPE_CARGO);
        $data['user_id'] = $other->id;

        $advertisement = $this->service()->create($user, $data);

        $this->assertSame($user->id, $advertisement->user_id);
    }

    // -----------------------------------------------------------------
    // Suspended/Banned: نه ثبت، نه ویرایش
    // -----------------------------------------------------------------

    public function test_suspended_user_cannot_create(): void
    {
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        $this->expectException(AuthorizationException::class);
        $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
    }

    public function test_banned_user_cannot_create(): void
    {
        $user = User::factory()->banned()->create();
        $user->assignRole('user');

        $this->expectException(AuthorizationException::class);
        $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
    }

    public function test_suspended_user_cannot_edit_own_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        $user->forceFill(['status' => User::STATUS_SUSPENDED, 'suspended_until' => now()->addDays(3)])->save();

        $this->expectException(AuthorizationException::class);
        $this->service()->update($user, $advertisement, ['title' => 'changed']);
    }

    public function test_banned_user_cannot_edit_own_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        $user->forceFill(['status' => User::STATUS_BANNED])->save();

        $this->expectException(AuthorizationException::class);
        $this->service()->update($user, $advertisement, ['title' => 'changed']);
    }

    /**
     * رجوع به docblock AdvertisementService::guardActorIsActive(): بدون این
     * بررسی مستقل، Gate::before سراسری (AppServiceProvider، Phase 1) این
     * عملیات را برای super_admin بدون توجه به وضعیت Banned او Bypass
     * می‌کرد، چون «create» در فهرست استثنای آن Gate::before نیست. تنها راه
     * واقعی برای این‌که یک super_admin به وضعیت Banned برسد، Ban شدن توسط
     * Owner است (طبق RoleHierarchy — رجوع به UserPolicy::ban()).
     */
    public function test_banned_super_admin_cannot_create_despite_global_gate_before_bypass(): void
    {
        $superAdmin = User::factory()->banned()->create();
        $superAdmin->assignRole('super_admin');

        $this->expectException(AuthorizationException::class);
        $this->service()->create($superAdmin, $this->baseData(Advertisement::TYPE_CARGO));
    }

    // -----------------------------------------------------------------
    // مالک در برابر غیر مالک
    // -----------------------------------------------------------------

    public function test_owner_can_edit_own_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        $updated = $this->service()->update($user, $advertisement, ['title' => 'New title']);

        $this->assertSame('New title', $updated->title);
    }

    public function test_non_owner_regular_user_cannot_edit(): void
    {
        $owner = $this->makeUser();
        $other = $this->makeUser();
        $advertisement = $this->service()->create($owner, $this->baseData(Advertisement::TYPE_CARGO));

        $this->expectException(AuthorizationException::class);
        $this->service()->update($other, $advertisement, ['title' => 'Hacked title']);
    }

    public function test_admin_can_edit_others_advertisement(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();
        $advertisement = $this->service()->create($owner, $this->baseData(Advertisement::TYPE_CARGO));

        $updated = $this->service()->update($admin, $advertisement, ['title' => 'Admin edited']);

        $this->assertSame('Admin edited', $updated->title);
    }

    public function test_update_ignores_non_material_fields_submitted_by_caller(): void
    {
        $owner = $this->makeUser();
        $advertisement = $this->service()->create($owner, $this->baseData(Advertisement::TYPE_CARGO));

        $updated = $this->service()->update($owner, $advertisement, [
            'title' => 'Legit change',
            'status' => Advertisement::STATUS_ARCHIVED,
            'approved_by' => $owner->id,
        ]);

        $this->assertSame('Legit change', $updated->title);
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $updated->status);
        $this->assertNull($updated->approved_by);
    }

    // -----------------------------------------------------------------
    // ویرایش مسافر منتشرشده → pending_review / بار و همسفر بدون تغییر
    // -----------------------------------------------------------------

    public function test_owner_editing_material_field_on_published_traveler_ad_returns_to_pending_review(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $this->service()->approve($this->makeAdmin(), $advertisement);
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);

        $updated = $this->service()->update($user, $advertisement, ['title' => 'Updated traveler title']);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $updated->status);
    }

    public function test_owner_editing_published_cargo_ad_stays_published(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        $updated = $this->service()->update($user, $advertisement, ['title' => 'Updated cargo title']);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $updated->status);
    }

    public function test_owner_editing_published_companion_ad_stays_published(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_COMPANION));

        $updated = $this->service()->update($user, $advertisement, ['description' => 'Updated companion description']);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $updated->status);
    }

    // -----------------------------------------------------------------
    // اقدامات مدیریتی: approve / reject / suspend / restore / archive
    // -----------------------------------------------------------------

    public function test_admin_can_approve_pending_review_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();

        $approved = $this->service()->approve($admin, $advertisement);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $approved->status);
        $this->assertSame($admin->id, $approved->approved_by);
        $this->assertNotNull($approved->approved_at);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'advertisement.approved',
            'subject_id' => $advertisement->id,
        ]);
    }

    public function test_approve_fails_when_advertisement_is_not_pending_review(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();

        $this->expectException(RuntimeException::class);
        $this->service()->approve($admin, $advertisement);
    }

    // -----------------------------------------------------------------
    // Registered Traveler approval — per advertisement (product rule: an
    // approved verification only authorizes the exact advertisement it is
    // linked to via TravelerVerification.advertisement_id; a different
    // advertisement — even with identical route/date/user — is never
    // authorized by it). Gated behind advertisement_registered_traveler_
    // required, same as every other AdvertisementEligibilityService rule.
    // -----------------------------------------------------------------

    public function test_traveler_advertisement_with_its_own_approved_verification_can_be_approved(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));

        TravelerVerification::factory()
            ->for($user)
            ->forAdvertisement($advertisement)
            ->approved()
            ->create(['flight_date' => now()->addDays(5)->toDateString()]);

        $approved = $this->service()->approve($this->makeAdmin(), $advertisement);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $approved->status);
    }

    public function test_traveler_advertisement_without_its_own_verification_cannot_be_approved(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->approve($this->makeAdmin(), $advertisement);
    }

    public function test_a_verification_approved_for_one_advertisement_does_not_authorize_a_second_identical_route_advertisement(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $user = $this->makeUser();
        $data = $this->baseData(Advertisement::TYPE_TRAVELER);

        $advertisementA = $this->service()->create($user, $data);
        $advertisementB = $this->service()->create($user, $data); // identical route/date/user

        TravelerVerification::factory()
            ->for($user)
            ->forAdvertisement($advertisementA)
            ->approved()
            ->create([
                'origin_country' => $data['origin_country'],
                'origin_city' => $data['origin_city'],
                'destination_country' => $data['destination_country'],
                'destination_city' => $data['destination_city'],
                'flight_date' => $data['travel_date'],
            ]);

        // Advertisement A itself may still be approved using its own verification.
        $approvedA = $this->service()->approve($this->makeAdmin(), $advertisementA->fresh());
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $approvedA->status);

        // Advertisement B must NOT be approvable via A's verification, even
        // though route/date/user are byte-for-byte identical.
        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->approve($this->makeAdmin(), $advertisementB->fresh());
    }

    public function test_registered_traveler_approval_gate_is_skipped_when_setting_is_off(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));

        $approved = $this->service()->approve($this->makeAdmin(), $advertisement);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $approved->status);
    }

    /**
     * Non-traveler advertisements never naturally reach pending_review
     * (they auto-publish at create()), so the row is forced into that
     * status here purely to exercise approve()'s type-scoping directly.
     */
    public function test_registered_traveler_approval_gate_never_applies_to_non_traveler_types(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $user = $this->makeUser();
        $cargo = Advertisement::factory()->for($user)->cargo()->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
        ]);

        $approved = $this->service()->approve($this->makeAdmin(), $cargo);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $approved->status);
    }

    public function test_admin_can_reject_pending_review_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();

        $rejected = $this->service()->reject($admin, $advertisement, 'Missing route details');

        $this->assertSame(Advertisement::STATUS_REJECTED, $rejected->status);
        $this->assertSame('Missing route details', $rejected->rejection_reason);
    }

    public function test_reject_fails_when_advertisement_is_not_pending_review(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();

        $this->expectException(RuntimeException::class);
        $this->service()->reject($admin, $advertisement);
    }

    public function test_admin_can_suspend_published_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();

        $suspended = $this->service()->suspend($admin, $advertisement, 'Reported by another user');

        $this->assertSame(Advertisement::STATUS_SUSPENDED, $suspended->status);
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'advertisement.suspended',
            'subject_id' => $advertisement->id,
        ]);
    }

    public function test_suspend_fails_when_advertisement_is_not_published(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();

        $this->expectException(RuntimeException::class);
        $this->service()->suspend($admin, $advertisement);
    }

    public function test_admin_can_restore_suspended_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();
        $advertisement = $this->service()->suspend($admin, $advertisement);

        $restored = $this->service()->restore($admin, $advertisement);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $restored->status);
    }

    public function test_restore_fails_when_advertisement_is_not_suspended(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();

        $this->expectException(RuntimeException::class);
        $this->service()->restore($admin, $advertisement);
    }

    public function test_admin_can_archive_published_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();

        $archived = $this->service()->archive($admin, $advertisement);

        $this->assertSame(Advertisement::STATUS_ARCHIVED, $archived->status);
    }

    public function test_archive_fails_for_pending_review_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();

        $this->expectException(RuntimeException::class);
        $this->service()->archive($admin, $advertisement);
    }

    public function test_archive_fails_when_already_archived(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();
        $this->service()->archive($admin, $advertisement);

        $this->expectException(RuntimeException::class);
        $this->service()->archive($admin, $advertisement);
    }

    // -----------------------------------------------------------------
    // Phase 20 Hardening، مورد 11.1 — transitionAsModerator() باید ردیف
    // را با lockForUpdate() تازه بخواند و پیش‌شرط را دوباره روی آن بررسی
    // کند، نه روی نسخه Unlocked ای که Caller از قبل در اختیار داشت. دو
    // متغیر PHP جدا برای همان یک ردیف دقیقاً همان چیزی را شبیه‌سازی
    // می‌کند که دو درخواست هم‌زمان واقعی (مثلاً پنل ادمین وب و دستور
    // Staff تلگرام) تجربه می‌کنند: هر دو قبل از هر نوشتنی، ردیف را در
    // وضعیت یکسان خوانده‌اند.
    // -----------------------------------------------------------------

    public function test_a_stale_reject_after_another_moderator_already_approved_fails_instead_of_silently_overwriting(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();

        // دو کپی مستقل از همان ردیف — هر دو هنوز pending_review را
        // می‌بینند، دقیقاً مثل دو درخواست هم‌زمان که هر دو قبل از هر
        // Commit ای صفحه/دستور خود را بارگذاری کرده‌اند.
        $forApprovingModerator = Advertisement::find($advertisement->id);
        $forRejectingModerator = Advertisement::find($advertisement->id);

        $this->service()->approve($admin, $forApprovingModerator);

        // Moderator دوم همچنان نسخه Stale (pending_review) خودش را در
        // دست دارد. پیش از رفع اشکال 11.1، transitionAsModerator() مستقیم
        // همان نسخه را می‌نوشت و تصمیم Approve را بی‌سروصدا Overwrite
        // می‌کرد. اکنون باید با همان پیام آشنای پیش‌شرط رد شود.
        try {
            $this->service()->reject($admin, $forRejectingModerator, 'stale rejection attempt');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Only a pending_review advertisement can be rejected.', $e->getMessage());
        }

        $this->assertSame(
            Advertisement::STATUS_PUBLISHED,
            $advertisement->fresh()->status,
            'The first (approve) decision must win — the stale reject must not overwrite it.'
        );
        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'advertisement.approved',
            'subject_id' => $advertisement->id,
        ]);
        $this->assertDatabaseMissing('admin_audit_logs', [
            'action' => 'advertisement.rejected',
            'subject_id' => $advertisement->id,
        ]);
    }

    public function test_a_second_stale_suspend_attempt_after_another_moderator_already_suspended_fails_cleanly(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();

        $forFirstModerator = Advertisement::find($advertisement->id);
        $forSecondModerator = Advertisement::find($advertisement->id);

        $this->service()->suspend($admin, $forFirstModerator, 'first report');

        try {
            $this->service()->suspend($admin, $forSecondModerator, 'second, later report');
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException $e) {
            $this->assertSame('Only a published advertisement can be suspended.', $e->getMessage());
        }

        $this->assertSame(Advertisement::STATUS_SUSPENDED, $advertisement->fresh()->status);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.suspended')->where('subject_id', $advertisement->id)->count(),
            'A stale duplicate suspend attempt must not create a second audit log entry.'
        );
    }

    // -----------------------------------------------------------------
    // cancelByOwner() — Phase 16D, narrow owner-only withdrawal
    // -----------------------------------------------------------------

    public function test_owner_can_cancel_a_pending_review_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));

        $cancelled = $this->service()->cancelByOwner($user, $advertisement);

        $this->assertSame(Advertisement::STATUS_ARCHIVED, $cancelled->status);
    }

    public function test_owner_can_cancel_a_published_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        $cancelled = $this->service()->cancelByOwner($user, $advertisement);

        $this->assertSame(Advertisement::STATUS_ARCHIVED, $cancelled->status);
    }

    public function test_cancel_by_owner_never_touches_approved_by_or_approved_at(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $this->assertNull($advertisement->approved_by);

        $cancelled = $this->service()->cancelByOwner($user, $advertisement);

        $this->assertNull($cancelled->approved_by);
        $this->assertNull($cancelled->approved_at);
    }

    public function test_non_owner_cannot_cancel_via_cancel_by_owner(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $other = $this->makeUser();

        $this->expectException(AuthorizationException::class);
        $this->service()->cancelByOwner($other, $advertisement);
    }

    public function test_admin_cannot_cancel_another_users_advertisement_via_cancel_by_owner(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();

        $this->expectException(AuthorizationException::class);
        $this->service()->cancelByOwner($admin, $advertisement);
    }

    public function test_cancel_by_owner_fails_for_a_suspended_advertisement(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();
        $this->service()->suspend($admin, $advertisement);

        $this->expectException(RuntimeException::class);
        $this->service()->cancelByOwner($user, $advertisement->fresh());
    }

    public function test_cancel_by_owner_fails_when_already_archived(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $this->service()->cancelByOwner($user, $advertisement);

        $this->expectException(RuntimeException::class);
        $this->service()->cancelByOwner($user, $advertisement->fresh());
    }

    public function test_cancel_by_owner_writes_an_audit_log_entry(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        $this->service()->cancelByOwner($user, $advertisement);

        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.cancelled_by_owner')->where('subject_id', $advertisement->id)->count()
        );
    }

    public function test_cancel_by_owner_does_not_hard_delete(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        $this->service()->cancelByOwner($user, $advertisement);

        $this->assertDatabaseHas('advertisements', ['id' => $advertisement->id, 'status' => Advertisement::STATUS_ARCHIVED]);
    }

    public function test_moderator_without_permission_cannot_approve(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        $this->expectException(AuthorizationException::class);
        $this->service()->approve($moderator, $advertisement);
    }

    public function test_moderator_with_manage_advertisements_permission_can_approve(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('manage-advertisements');

        $approved = $this->service()->approve($moderator, $advertisement);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $approved->status);
    }

    // -----------------------------------------------------------------
    // اقدام مدیریتی (فیلد اداری) نباید با قید بازگشت به pending_review تداخل کند
    // -----------------------------------------------------------------

    public function test_suspending_a_published_traveler_ad_is_not_blocked_by_the_material_field_guard(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();
        $advertisement = $this->service()->approve($admin, $advertisement);
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);

        $suspended = $this->service()->suspend($admin, $advertisement, 'policy violation');

        $this->assertSame(Advertisement::STATUS_SUSPENDED, $suspended->status);
    }

    // -----------------------------------------------------------------
    // Phase 2 Slice 11C-A — AdvertisementEligibilityService wiring.
    // Full rule-by-rule coverage lives in
    // tests/Feature/Advertisement/AdvertisementEligibilityServiceTest.php;
    // these confirm create() actually consults it end-to-end.
    // -----------------------------------------------------------------

    public function test_create_is_unaffected_by_eligibility_rules_when_all_settings_are_at_their_seeded_defaults(): void
    {
        $this->seed(\Database\Seeders\SettingsSeeder::class);

        $advertisement = $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_CARGO));

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);
    }

    public function test_create_throws_eligibility_exception_when_monthly_limit_enabled_and_exceeded(): void
    {
        Setting::set('advertisement_monthly_limit_enabled', true);
        Setting::set('free_active_listings_per_month', 1);

        $user = $this->makeUser();
        $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        $this->expectException(AdvertisementEligibilityException::class);
        $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
    }

    /**
     * Product rule: creation of a traveler advertisement must never depend
     * on any previously approved TravelerVerification — it always starts
     * pending_review regardless of this Setting or verification state. The
     * actual per-advertisement gate lives in approve() (see the
     * "Registered Traveler approval — per advertisement" section below),
     * where the Advertisement already has a real primary key to check
     * against.
     */
    public function test_create_allows_traveler_type_without_any_verification_and_starts_pending_review(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $advertisement = $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_TRAVELER));

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->status);
    }

    public function test_create_ignores_registered_traveler_rule_for_non_traveler_types_even_when_required(): void
    {
        Setting::set('advertisement_registered_traveler_required', true);

        $advertisement = $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_CARGO));

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);
    }

    // -----------------------------------------------------------------
    // Phase 2 Slice 11E-1 — AdvertisementPublisher wiring via create().
    // Job-level behavior (missing chat id, message content, no sensitive
    // information, Telegram failure handling, dispatch-level uniqueness)
    // lives in tests/Feature/Jobs/PublishAdvertisementToTelegramJobTest.php;
    // these confirm create() actually dispatches (or correctly does not
    // dispatch) end-to-end, for each auto-publish type.
    // -----------------------------------------------------------------

    public function test_cargo_creation_dispatches_a_publish_job_per_destination_when_enabled(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        $advertisement = $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_CARGO));

        Queue::assertPushed(PublishAdvertisementToTelegramJob::class, 2);
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id
            && $job->destination === 'group'
            && $job->event === 'published');
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id
            && $job->destination === 'channel'
            && $job->event === 'published');
    }

    public function test_companion_creation_dispatches_a_publish_job_per_destination_when_enabled(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        $advertisement = $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_COMPANION));

        Queue::assertPushed(PublishAdvertisementToTelegramJob::class, 2);
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id);
    }

    public function test_traveler_creation_never_dispatches_a_publish_job_even_when_enabled(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_TRAVELER));

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_creation_dispatches_no_publish_job_when_the_feature_setting_is_at_its_seeded_default(): void
    {
        Queue::fake();
        $this->seed(\Database\Seeders\SettingsSeeder::class);

        $this->service()->create($this->makeUser(), $this->baseData(Advertisement::TYPE_CARGO));

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_eligibility_rejection_dispatches_no_publish_job(): void
    {
        Setting::set('telegram_publish_enabled', true);
        Setting::set('advertisement_monthly_limit_enabled', true);
        Setting::set('free_active_listings_per_month', 1);
        $user = $this->makeUser();
        $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        Queue::fake();

        try {
            $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
            $this->fail('Expected AdvertisementEligibilityException was not thrown.');
        } catch (AdvertisementEligibilityException) {
            // expected — the second create() must be rejected before any
            // row is saved and before any job is ever dispatched.
        }

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_suspended_user_creation_attempt_dispatches_no_publish_job(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);
        $user = User::factory()->suspended()->create();
        $user->assignRole('user');

        try {
            $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
            $this->fail('Expected AuthorizationException was not thrown.');
        } catch (AuthorizationException) {
            // expected
        }

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_invalid_type_dispatches_no_publish_job(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);
        $data = $this->baseData(Advertisement::TYPE_CARGO);
        $data['type'] = 'not-a-real-type';

        try {
            $this->service()->create($this->makeUser(), $data);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected
        }

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Phase 2 Slice 11E-2 — AdvertisementPublisher wiring via approve()/
    // restore(). Distinct event names (traveler_approved/restored) from
    // create()'s "published" event, dispatched only from these two
    // moderator actions — never from reject/suspend/archive.
    //
    // Phase 17C-1 — restore()'s publish is no longer traveler-only (see
    // AdvertisementService::publishModeratorEvent()'s docblock); approve()
    // remains traveler-only in practice since cargo/companion never enter
    // pending_review.
    // -----------------------------------------------------------------

    public function test_approving_a_pending_review_traveler_dispatches_a_publish_job_per_destination(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();

        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        $this->service()->approve($admin, $advertisement);

        Queue::assertPushed(PublishAdvertisementToTelegramJob::class, 2);
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id
            && $job->destination === 'group'
            && $job->event === 'traveler_approved');
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id
            && $job->destination === 'channel'
            && $job->event === 'traveler_approved');
    }

    public function test_approve_dispatches_no_publish_job_when_the_feature_setting_is_at_its_seeded_default(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();

        Queue::fake();
        $this->seed(\Database\Seeders\SettingsSeeder::class);

        $this->service()->approve($admin, $advertisement);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_approve_failing_the_pending_review_guard_dispatches_no_publish_job(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();

        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        try {
            $this->service()->approve($admin, $advertisement);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected — advertisement is already published, not pending_review
        }

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_duplicate_approve_attempt_dispatches_no_second_publish_job(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();
        Setting::set('telegram_publish_enabled', true);

        $this->service()->approve($admin, $advertisement);

        Queue::fake();

        try {
            $this->service()->approve($admin, $advertisement->fresh());
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected — the first approve() already moved status to
            // published, so the second call fails the pending_review guard
        }

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_restoring_a_suspended_traveler_dispatches_a_publish_job_per_destination(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();
        $advertisement = $this->service()->approve($admin, $advertisement);
        $advertisement = $this->service()->suspend($admin, $advertisement);

        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        $this->service()->restore($admin, $advertisement);

        Queue::assertPushed(PublishAdvertisementToTelegramJob::class, 2);
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id
            && $job->destination === 'group'
            && $job->event === 'restored');
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id
            && $job->destination === 'channel'
            && $job->event === 'restored');
    }

    /**
     * Phase 17C-1 — previously this asserted the opposite (no publish job
     * at all for a restored cargo advertisement), which was the bug this
     * Slice fixes: suspend() has no type restriction, so a published
     * cargo/companion ad could be suspended (retracted from Telegram) and
     * then restored on the Website without ever being re-published — see
     * AdvertisementService::publishModeratorEvent()'s docblock.
     */
    public function test_restoring_a_suspended_cargo_advertisement_dispatches_a_publish_job_per_destination(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();
        $advertisement = $this->service()->suspend($admin, $advertisement);

        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        $this->service()->restore($admin, $advertisement);

        Queue::assertPushed(PublishAdvertisementToTelegramJob::class, 2);
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id
            && $job->destination === 'group'
            && $job->event === 'restored');
        Queue::assertPushed(fn (PublishAdvertisementToTelegramJob $job) => $job->advertisementId === $advertisement->id
            && $job->destination === 'channel'
            && $job->event === 'restored');
    }

    /**
     * Phase 17C-1 — companion is the third type; confirms the fix is not
     * accidentally traveler/cargo-specific.
     */
    public function test_restoring_a_suspended_companion_advertisement_dispatches_a_publish_job_per_destination(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_COMPANION));
        $admin = $this->makeAdmin();
        $advertisement = $this->service()->suspend($admin, $advertisement);

        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        $this->service()->restore($admin, $advertisement);

        Queue::assertPushed(PublishAdvertisementToTelegramJob::class, 2);
    }

    public function test_restoring_a_suspended_advertisement_dispatches_no_publish_job_when_the_feature_setting_is_at_its_seeded_default(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();
        $advertisement = $this->service()->suspend($admin, $advertisement);

        Queue::fake();
        $this->seed(\Database\Seeders\SettingsSeeder::class);

        $this->service()->restore($admin, $advertisement);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_restore_failing_the_suspended_guard_dispatches_no_publish_job(): void
    {
        $user = $this->makeUser();
        $advertisement = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $admin = $this->makeAdmin();

        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        try {
            $this->service()->restore($admin, $advertisement);
            $this->fail('Expected RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected — advertisement is pending_review, not suspended
        }

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    public function test_reject_suspend_and_archive_never_dispatch_a_publish_job(): void
    {
        $user = $this->makeUser();
        $rejectedCandidate = $this->service()->create($user, $this->baseData(Advertisement::TYPE_TRAVELER));
        $suspendCandidate = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));
        $admin = $this->makeAdmin();
        $archiveCandidate = $this->service()->create($user, $this->baseData(Advertisement::TYPE_CARGO));

        Queue::fake();
        Setting::set('telegram_publish_enabled', true);

        $this->service()->reject($admin, $rejectedCandidate, 'Not eligible');
        $this->service()->suspend($admin, $suspendCandidate, 'Reported');
        $this->service()->archive($admin, $archiveCandidate);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Phase 17D — retractTelegramPublicationsManually(): manual,
    // cleanup-only staff Telegram retraction/retry. Reuses the exact same
    // RetractAdvertisementTelegramPublicationsJob every automatic path
    // already uses; the job's own execution behavior (deletion mechanics,
    // idempotency, sensitive-data handling) is already covered exhaustively
    // in tests/Feature/Jobs/RetractAdvertisementTelegramPublicationsJobTest.php
    // — these tests only cover this method's own authorization/eligibility
    // gating and dispatch/audit wiring.
    // -----------------------------------------------------------------

    public function test_admin_can_manually_retract_an_inactive_advertisements_telegram_publication(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        $this->sentPublication($advertisement);
        Queue::fake();

        $result = $this->service()->retractTelegramPublicationsManually($admin, $advertisement);

        $this->assertTrue($result);
        Queue::assertPushed(fn (RetractAdvertisementTelegramPublicationsJob $job) => $job->advertisementId === $advertisement->id);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.telegram_retraction_requested')->where('subject_id', $advertisement->id)->count()
        );
    }

    public function test_manual_retraction_is_refused_for_a_still_published_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();
        $this->sentPublication($advertisement);
        Queue::fake();

        $this->expectException(AuthorizationException::class);

        try {
            $this->service()->retractTelegramPublicationsManually($admin, $advertisement);
        } finally {
            Queue::assertNotPushed(RetractAdvertisementTelegramPublicationsJob::class);
            $this->assertSame(0, AdminAuditLog::where('action', 'advertisement.telegram_retraction_requested')->count());
        }
    }

    public function test_manual_retraction_with_nothing_eligible_returns_false_and_writes_no_audit_entry(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        // No publication rows at all for this advertisement.
        Queue::fake();

        $result = $this->service()->retractTelegramPublicationsManually($admin, $advertisement);

        $this->assertFalse($result);
        Queue::assertNotPushed(RetractAdvertisementTelegramPublicationsJob::class);
        $this->assertSame(0, AdminAuditLog::where('action', 'advertisement.telegram_retraction_requested')->count());
    }

    public function test_manual_retraction_ignores_an_already_retracted_publication(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        $this->sentPublication($advertisement, ['status' => AdvertisementTelegramPublication::STATUS_RETRACTED, 'retracted_at' => now()]);
        Queue::fake();

        $result = $this->service()->retractTelegramPublicationsManually($admin, $advertisement);

        $this->assertFalse($result);
        Queue::assertNotPushed(RetractAdvertisementTelegramPublicationsJob::class);
    }

    /**
     * A repeated manual click — the second one arriving after the first
     * has already run its course (simulated here by the row already being
     * `retracted`, exactly what RetractAdvertisementTelegramPublicationsJob
     * itself would have left behind) — must be a safe no-op: no second
     * dispatch, no second audit entry.
     */
    public function test_repeated_manual_retraction_after_the_publication_is_already_retracted_is_idempotent(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        $publication = $this->sentPublication($advertisement);
        Queue::fake();

        $first = $this->service()->retractTelegramPublicationsManually($admin, $advertisement);
        $publication->forceFill(['status' => AdvertisementTelegramPublication::STATUS_RETRACTED, 'retracted_at' => now()])->save();
        $second = $this->service()->retractTelegramPublicationsManually($admin, $advertisement);

        $this->assertTrue($first);
        $this->assertFalse($second);
        Queue::assertPushed(RetractAdvertisementTelegramPublicationsJob::class, 1);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.telegram_retraction_requested')->where('subject_id', $advertisement->id)->count()
        );
    }

    public function test_regular_user_cannot_manually_retract_telegram_publications(): void
    {
        $user = $this->makeUser();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_REJECTED]);
        $this->sentPublication($advertisement);
        Queue::fake();

        $this->expectException(AuthorizationException::class);
        $this->service()->retractTelegramPublicationsManually($user, $advertisement);
    }

    public function test_suspended_admin_cannot_manually_retract_telegram_publications(): void
    {
        $admin = User::factory()->suspended()->create();
        $admin->assignRole('admin');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);
        $this->sentPublication($advertisement);
        Queue::fake();

        $this->expectException(AuthorizationException::class);
        $this->service()->retractTelegramPublicationsManually($admin, $advertisement);
    }

    public function test_moderator_without_permission_cannot_manually_retract_telegram_publications(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_EXPIRED]);
        $this->sentPublication($advertisement);
        Queue::fake();

        $this->expectException(AuthorizationException::class);
        $this->service()->retractTelegramPublicationsManually($moderator, $advertisement);
    }

    public function test_moderator_with_manage_advertisements_permission_can_manually_retract_telegram_publications(): void
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('manage-advertisements');
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_EXPIRED]);
        $this->sentPublication($advertisement);
        Queue::fake();

        $result = $this->service()->retractTelegramPublicationsManually($moderator, $advertisement);

        $this->assertTrue($result);
    }

    // -----------------------------------------------------------------
    // Phase 12A — AdvertisementService::expireDueForSystemSweep(). Full
    // sweep-command behavior (chunking, per-record failure isolation,
    // scheduler registration) lives in tests/Feature/AdvertisementExpiryTest.php;
    // these cover the Service method itself in isolation.
    // -----------------------------------------------------------------

    public function test_expire_due_for_system_sweep_transitions_a_due_published_advertisement(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->subDay(),
        ]);

        $result = $this->service()->expireDueForSystemSweep($advertisement);

        $this->assertNotNull($result);
        $this->assertSame(Advertisement::STATUS_EXPIRED, $result->status);
        $this->assertSame(Advertisement::STATUS_EXPIRED, $advertisement->fresh()->status);
    }

    public function test_expire_due_for_system_sweep_returns_null_for_a_published_advertisement_not_yet_due(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->addDay(),
        ]);

        $result = $this->service()->expireDueForSystemSweep($advertisement);

        $this->assertNull($result);
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_expire_due_for_system_sweep_returns_null_for_a_pending_review_advertisement(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'expires_at' => now()->subDay(),
        ]);

        $result = $this->service()->expireDueForSystemSweep($advertisement);

        $this->assertNull($result);
        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->fresh()->status);
    }

    public function test_expire_due_for_system_sweep_writes_an_audit_log_with_a_null_actor(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->subDay(),
        ]);

        $this->service()->expireDueForSystemSweep($advertisement);

        $log = AdminAuditLog::where('action', 'advertisement.auto_expired')
            ->where('subject_id', $advertisement->id)
            ->firstOrFail();

        $this->assertNull($log->actor_user_id);
        $this->assertSame(Advertisement::class, $log->subject_type);
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $log->before_json['status']);
        $this->assertSame(Advertisement::STATUS_EXPIRED, $log->after_json['status']);
    }

    public function test_expire_due_for_system_sweep_a_second_time_on_the_same_advertisement_is_a_safe_no_op(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'expires_at' => now()->subDay(),
        ]);

        $first = $this->service()->expireDueForSystemSweep($advertisement);
        $second = $this->service()->expireDueForSystemSweep($advertisement);

        $this->assertNotNull($first);
        $this->assertNull($second);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.auto_expired')->where('subject_id', $advertisement->id)->count(),
            'A second invocation for the same advertisement must not write a duplicate audit log entry.'
        );
    }

    public function test_expire_due_for_system_sweep_never_dispatches_a_publish_job(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->traveler()->published()->create([
            'expires_at' => now()->subDay(),
        ]);

        $this->service()->expireDueForSystemSweep($advertisement);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Phase 12B-1 — AdvertisementService::calculateExpiresAt(). Pure
    // calculation only: not called from create()/update()/approve()/
    // restore() or anywhere else yet (that wiring is a separate, later
    // Slice). These tests call the method directly and never assert on
    // any create()/update()/approve() side effect.
    // -----------------------------------------------------------------

    public function test_traveler_expiration_is_the_end_of_the_day_after_travel_date(): void
    {
        $advertisement = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_TRAVELER,
            'travel_date' => '2026-08-10',
        ]);

        $result = $this->service()->calculateExpiresAt($advertisement);

        $this->assertNotNull($result);
        $this->assertTrue($result->isSameDay(CarbonImmutable::parse('2026-08-11')));
        $this->assertSame('23:59:59', $result->format('H:i:s'));
    }

    public function test_traveler_calculation_respects_the_project_timezone(): void
    {
        $advertisement = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_TRAVELER,
            'travel_date' => '2026-08-10',
        ]);

        $result = $this->service()->calculateExpiresAt($advertisement);

        $this->assertSame(config('app.timezone'), $result->getTimezone()->getName());
    }

    public function test_traveler_with_null_travel_date_returns_null(): void
    {
        $advertisement = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_TRAVELER,
            'travel_date' => null,
        ]);

        $this->assertNull($this->service()->calculateExpiresAt($advertisement));
    }

    public function test_cargo_fallback_uses_the_configured_duration(): void
    {
        Config::set('koolbar.advertisements.default_listing_duration_days', 30);
        $reference = CarbonImmutable::parse('2026-01-01 00:00:00');
        $advertisement = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_CARGO,
            'travel_date' => null,
        ]);

        $result = $this->service()->calculateExpiresAt($advertisement, $reference);

        $this->assertNotNull($result);
        $this->assertTrue($result->equalTo($reference->addDays(30)));
    }

    public function test_companion_fallback_uses_the_configured_duration(): void
    {
        Config::set('koolbar.advertisements.default_listing_duration_days', 30);
        $reference = CarbonImmutable::parse('2026-01-01 00:00:00');
        $advertisement = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_COMPANION,
            'travel_date' => null,
        ]);

        $result = $this->service()->calculateExpiresAt($advertisement, $reference);

        $this->assertNotNull($result);
        $this->assertTrue($result->equalTo($reference->addDays(30)));
    }

    public function test_cargo_and_companion_use_the_travel_date_rule_when_present_instead_of_the_fallback(): void
    {
        $cargo = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_CARGO,
            'travel_date' => '2026-08-10',
        ]);
        $companion = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_COMPANION,
            'travel_date' => '2026-08-10',
        ]);

        $cargoResult = $this->service()->calculateExpiresAt($cargo);
        $companionResult = $this->service()->calculateExpiresAt($companion);

        $this->assertTrue($cargoResult->isSameDay(CarbonImmutable::parse('2026-08-11')));
        $this->assertTrue($companionResult->isSameDay(CarbonImmutable::parse('2026-08-11')));
    }

    public function test_changing_the_configured_duration_changes_the_calculated_result(): void
    {
        $reference = CarbonImmutable::parse('2026-01-01 00:00:00');
        $advertisement = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_CARGO,
            'travel_date' => null,
        ]);

        Config::set('koolbar.advertisements.default_listing_duration_days', 10);
        $shortResult = $this->service()->calculateExpiresAt($advertisement, $reference);

        Config::set('koolbar.advertisements.default_listing_duration_days', 45);
        $longResult = $this->service()->calculateExpiresAt($advertisement, $reference);

        $this->assertTrue($shortResult->equalTo($reference->addDays(10)));
        $this->assertTrue($longResult->equalTo($reference->addDays(45)));
        $this->assertFalse($shortResult->equalTo($longResult));
    }

    public function test_unsupported_type_returns_null_safely(): void
    {
        $advertisement = Advertisement::factory()->make([
            'type' => 'not-a-real-type',
            'travel_date' => '2026-08-10',
        ]);

        $this->assertNull($this->service()->calculateExpiresAt($advertisement));
    }

    public function test_calculate_expires_at_does_not_persist_or_mutate_the_advertisement(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'type' => Advertisement::TYPE_TRAVELER,
            'travel_date' => '2026-08-10',
            'expires_at' => null,
        ]);
        $originalUpdatedAt = $advertisement->updated_at;

        $this->service()->calculateExpiresAt($advertisement);

        $this->assertNull($advertisement->expires_at);
        $fresh = $advertisement->fresh();
        $this->assertNull($fresh->expires_at);
        $this->assertTrue($originalUpdatedAt->equalTo($fresh->updated_at));
    }

    public function test_calculate_expires_at_does_not_mutate_the_travel_date_input(): void
    {
        $advertisement = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_TRAVELER,
            'travel_date' => '2026-08-10',
        ]);
        $originalTravelDate = $advertisement->travel_date->copy();

        $this->service()->calculateExpiresAt($advertisement);

        $this->assertTrue($originalTravelDate->equalTo($advertisement->travel_date));
        $this->assertSame('2026-08-10', $advertisement->travel_date->toDateString());
    }

    public function test_calculate_expires_at_never_triggers_a_telegram_job_or_request(): void
    {
        Queue::fake();
        Http::fake();
        Setting::set('telegram_publish_enabled', true);
        $advertisement = Advertisement::factory()->make([
            'type' => Advertisement::TYPE_CARGO,
            'travel_date' => '2026-08-10',
        ]);

        $this->service()->calculateExpiresAt($advertisement);

        Queue::assertNothingPushed();
        Http::assertNothingSent();
    }

    // -----------------------------------------------------------------
    // Phase 12B-2 — calculateExpiresAt() wired into create()/approve()/
    // restore()/update(). Pure-calculation coverage for the method itself
    // lives in the section above; these verify each lifecycle call site
    // actually persists the right value at the right moment (and only
    // then).
    // -----------------------------------------------------------------

    public function test_create_traveler_sets_expires_at_from_the_travel_date_rule(): void
    {
        $data = array_merge($this->baseData(Advertisement::TYPE_TRAVELER), ['travel_date' => '2026-08-10']);

        $advertisement = $this->service()->create($this->makeUser(), $data);

        $this->assertNotNull($advertisement->expires_at);
        $this->assertTrue($advertisement->expires_at->isSameDay(CarbonImmutable::parse('2026-08-11')));
        $this->assertSame('23:59:59', $advertisement->expires_at->format('H:i:s'));
    }

    public function test_create_traveler_with_null_travel_date_leaves_expires_at_null(): void
    {
        $data = array_merge($this->baseData(Advertisement::TYPE_TRAVELER), ['travel_date' => null]);

        $advertisement = $this->service()->create($this->makeUser(), $data);

        $this->assertNull($advertisement->expires_at);
    }

    public function test_create_cargo_uses_the_configured_fallback_when_no_travel_date(): void
    {
        Config::set('koolbar.advertisements.default_listing_duration_days', 30);
        $data = array_merge($this->baseData(Advertisement::TYPE_CARGO), ['travel_date' => null]);

        $advertisement = $this->service()->create($this->makeUser(), $data);

        $this->assertNotNull($advertisement->expires_at);
        $this->assertTrue($advertisement->expires_at->isSameDay(CarbonImmutable::now()->addDays(30)));
    }

    public function test_create_companion_uses_the_configured_fallback_when_no_travel_date(): void
    {
        Config::set('koolbar.advertisements.default_listing_duration_days', 30);
        $data = array_merge($this->baseData(Advertisement::TYPE_COMPANION), ['travel_date' => null]);

        $advertisement = $this->service()->create($this->makeUser(), $data);

        $this->assertNotNull($advertisement->expires_at);
        $this->assertTrue($advertisement->expires_at->isSameDay(CarbonImmutable::now()->addDays(30)));
    }

    public function test_create_cargo_uses_the_travel_date_rule_when_present(): void
    {
        $data = array_merge($this->baseData(Advertisement::TYPE_CARGO), ['travel_date' => '2026-08-10']);

        $advertisement = $this->service()->create($this->makeUser(), $data);

        $this->assertNotNull($advertisement->expires_at);
        $this->assertTrue($advertisement->expires_at->isSameDay(CarbonImmutable::parse('2026-08-11')));
    }

    public function test_approve_recalculates_expires_at_from_the_current_travel_date(): void
    {
        $user = $this->makeUser();
        $data = array_merge($this->baseData(Advertisement::TYPE_TRAVELER), ['travel_date' => '2026-08-10']);
        $advertisement = $this->service()->create($user, $data);
        $originalExpiresAt = $advertisement->expires_at;

        // Simulate the travel_date having changed since creation (e.g. a
        // prior update() call) without going through update() itself, so
        // this test isolates approve()'s own recompute rather than
        // relying on update()'s.
        $advertisement->forceFill(['travel_date' => '2026-09-20'])->save();

        $approved = $this->service()->approve($this->makeAdmin(), $advertisement);

        $this->assertNotNull($approved->expires_at);
        $this->assertFalse($approved->expires_at->equalTo($originalExpiresAt));
        $this->assertTrue($approved->expires_at->isSameDay(CarbonImmutable::parse('2026-09-21')));
    }

    public function test_restore_recalculates_expires_at_fresh(): void
    {
        $user = $this->makeUser();
        $admin = $this->makeAdmin();
        $data = array_merge($this->baseData(Advertisement::TYPE_CARGO), ['travel_date' => null]);
        $advertisement = $this->service()->create($user, $data);
        $advertisement = $this->service()->suspend($admin, $advertisement);

        // Force a stale/incorrect value directly, simulating a long
        // suspension window during which the originally-computed
        // expires_at became meaningless.
        $advertisement->forceFill(['expires_at' => now()->subYear()])->save();

        $restored = $this->service()->restore($admin, $advertisement);

        $this->assertNotNull($restored->expires_at);
        $this->assertTrue($restored->expires_at->isFuture());
        $this->assertTrue($restored->expires_at->isSameDay(CarbonImmutable::now()->addDays(30)));
    }

    public function test_update_published_traveler_travel_date_change_recalculates_expires_at_despite_reverting_to_pending_review(): void
    {
        $user = $this->makeUser();
        $data = array_merge($this->baseData(Advertisement::TYPE_TRAVELER), ['travel_date' => '2026-08-10']);
        $advertisement = $this->service()->create($user, $data);
        $advertisement = $this->service()->approve($this->makeAdmin(), $advertisement);

        $updated = $this->service()->update($user, $advertisement, ['travel_date' => '2026-09-20']);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $updated->status);
        $this->assertNotNull($updated->expires_at);
        $this->assertTrue($updated->expires_at->isSameDay(CarbonImmutable::parse('2026-09-21')));
    }

    public function test_update_published_cargo_travel_date_change_recalculates_expires_at(): void
    {
        $user = $this->makeUser();
        $data = array_merge($this->baseData(Advertisement::TYPE_CARGO), ['travel_date' => '2026-08-10']);
        $advertisement = $this->service()->create($user, $data);

        $updated = $this->service()->update($user, $advertisement, ['travel_date' => '2026-09-20']);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $updated->status);
        $this->assertNotNull($updated->expires_at);
        $this->assertTrue($updated->expires_at->isSameDay(CarbonImmutable::parse('2026-09-21')));
    }

    public function test_unrelated_update_does_not_change_expires_at(): void
    {
        $user = $this->makeUser();
        $data = array_merge($this->baseData(Advertisement::TYPE_CARGO), ['travel_date' => '2026-08-10']);
        $advertisement = $this->service()->create($user, $data);
        $originalExpiresAt = $advertisement->expires_at;

        $updated = $this->service()->update($user, $advertisement, ['title' => 'Updated title only']);

        $this->assertTrue($updated->expires_at->equalTo($originalExpiresAt));
    }

    public function test_submitting_the_same_travel_date_does_not_alter_expires_at(): void
    {
        $user = $this->makeUser();
        $data = array_merge($this->baseData(Advertisement::TYPE_CARGO), ['travel_date' => '2026-08-10']);
        $advertisement = $this->service()->create($user, $data);
        $originalExpiresAt = $advertisement->expires_at;

        $updated = $this->service()->update($user, $advertisement, ['travel_date' => '2026-08-10']);

        $this->assertTrue($updated->expires_at->equalTo($originalExpiresAt));
    }

    public function test_update_on_a_non_published_advertisement_does_not_touch_expires_at(): void
    {
        $user = $this->makeUser();
        $data = array_merge($this->baseData(Advertisement::TYPE_TRAVELER), ['travel_date' => '2026-08-10']);
        $advertisement = $this->service()->create($user, $data);
        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->status);
        $originalExpiresAt = $advertisement->expires_at;

        $updated = $this->service()->update($user, $advertisement, ['travel_date' => '2026-09-20']);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $updated->status);
        $this->assertTrue(
            ($originalExpiresAt === null && $updated->expires_at === null)
            || $originalExpiresAt->equalTo($updated->expires_at)
        );
    }

    public function test_past_calculated_expiration_does_not_change_status_to_expired(): void
    {
        $user = $this->makeUser();
        $data = array_merge($this->baseData(Advertisement::TYPE_CARGO), ['travel_date' => now()->subDays(30)->toDateString()]);

        $advertisement = $this->service()->create($user, $data);

        $this->assertTrue($advertisement->expires_at->isPast());
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->status);
    }

    public function test_expires_at_change_alone_does_not_dispatch_a_telegram_publish_job(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);
        $user = $this->makeUser();
        $data = array_merge($this->baseData(Advertisement::TYPE_CARGO), ['travel_date' => '2026-08-10']);
        $advertisement = $this->service()->create($user, $data);
        Queue::fake(); // reset: only interested in what update() does, not create()'s own publish

        $this->service()->update($user, $advertisement, ['travel_date' => '2026-09-20']);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }

    // -----------------------------------------------------------------
    // Phase 12B-3 — AdvertisementService::backfillExpiresAtForSystemSweep().
    // Full command-level coverage (chunking, dry-run/apply, per-record
    // failure isolation, scheduler-absence) lives in
    // tests/Feature/AdvertisementExpirationBackfillTest.php; these cover
    // the Service method itself in isolation, mirroring how
    // expireDueForSystemSweep()'s own direct tests are organized above.
    // -----------------------------------------------------------------

    public function test_backfill_populates_expires_at_for_an_eligible_published_advertisement(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'type' => Advertisement::TYPE_CARGO,
            'travel_date' => null,
            'expires_at' => null,
        ]);

        $result = $this->service()->backfillExpiresAtForSystemSweep($advertisement);

        $this->assertNotNull($result);
        $this->assertNotNull($result->expires_at);
        $this->assertNotNull($advertisement->fresh()->expires_at);
    }

    public function test_backfill_returns_null_for_a_non_published_advertisement(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->create([
            'status' => Advertisement::STATUS_PENDING_REVIEW,
            'expires_at' => null,
        ]);

        $result = $this->service()->backfillExpiresAtForSystemSweep($advertisement);

        $this->assertNull($result);
        $this->assertNull($advertisement->fresh()->expires_at);
    }

    public function test_backfill_never_overwrites_an_existing_expires_at(): void
    {
        $owner = User::factory()->create();
        $existing = now()->addDays(15)->startOfSecond();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'type' => Advertisement::TYPE_CARGO,
            'expires_at' => $existing,
        ]);

        $result = $this->service()->backfillExpiresAtForSystemSweep($advertisement);

        $this->assertNull($result);
        $this->assertTrue($existing->equalTo($advertisement->fresh()->expires_at));
    }

    public function test_backfill_returns_null_when_calculation_yields_null(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'type' => Advertisement::TYPE_TRAVELER,
            'travel_date' => null,
            'expires_at' => null,
        ]);

        $result = $this->service()->backfillExpiresAtForSystemSweep($advertisement);

        $this->assertNull($result);
        $this->assertNull($advertisement->fresh()->expires_at);
    }

    public function test_backfill_writes_an_audit_log_with_a_null_actor(): void
    {
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->published()->create([
            'type' => Advertisement::TYPE_CARGO,
            'travel_date' => null,
            'expires_at' => null,
        ]);

        $this->service()->backfillExpiresAtForSystemSweep($advertisement);

        $log = AdminAuditLog::where('action', 'advertisement.expires_at_backfilled')
            ->where('subject_id', $advertisement->id)
            ->firstOrFail();

        $this->assertNull($log->actor_user_id);
        $this->assertSame(Advertisement::class, $log->subject_type);
        $this->assertNull($log->before_json['expires_at']);
        $this->assertNotNull($log->after_json['expires_at']);
    }

    public function test_backfill_never_dispatches_a_publish_job(): void
    {
        Queue::fake();
        Setting::set('telegram_publish_enabled', true);
        $owner = User::factory()->create();
        $advertisement = Advertisement::factory()->for($owner)->traveler()->published()->create([
            'travel_date' => '2026-08-10',
            'expires_at' => null,
        ]);

        $this->service()->backfillExpiresAtForSystemSweep($advertisement);

        Queue::assertNotPushed(PublishAdvertisementToTelegramJob::class);
    }
}
