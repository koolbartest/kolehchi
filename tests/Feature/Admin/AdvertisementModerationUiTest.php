<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\AdvertisementModeration;
use App\Jobs\RetractAdvertisementTelegramPublicationsJob;
use App\Models\AdminAuditLog;
use App\Models\Advertisement;
use App\Models\AdvertisementTelegramPublication;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Phase 2 Slice 9 — پوشش پنل مدیریتی گردش‌کار آگهی. این Component هیچ
 * قانون مالکیت/انتقال Status/دیدپذیری خودش ندارد (رجوع به docblock
 * AdvertisementModeration) — این تست تمرکزش روی سیم‌کشی UI و مرزهای
 * امنیتی است، نه تکرار پوشش کامل AdvertisementServiceTest/AdvertisementPolicyTest
 * (Slice 2) که همان قوانین را از قبل کامل پوشش داده‌اند.
 */
class AdvertisementModerationUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');

        return $admin;
    }

    private function makeModeratorWithoutPermission(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');

        return $moderator;
    }

    private function makeModeratorWithPermission(): User
    {
        $moderator = $this->makeModeratorWithoutPermission();
        $moderator->givePermissionTo('manage-advertisements');

        return $moderator;
    }

    // -----------------------------------------------------------------
    // دسترسی
    // -----------------------------------------------------------------

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin/advertisements')->assertRedirect('/login');
    }

    public function test_regular_user_is_denied(): void
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        $this->actingAs($user)->get('/admin/advertisements')->assertForbidden();
    }

    public function test_moderator_without_permission_is_denied(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $this->actingAs($moderator)->get('/admin/advertisements')->assertForbidden();
    }

    public function test_moderator_with_permission_is_allowed(): void
    {
        $moderator = $this->makeModeratorWithPermission();

        $this->actingAs($moderator)->get('/admin/advertisements')->assertOk();
    }

    public function test_admin_is_allowed(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)->get('/admin/advertisements')->assertOk();
    }

    /**
     * AdvertisementPolicy::canModerate() (بدون تغییر از Slice 2) صریحاً
     * super_admin را در کنار owner/admin مجاز می‌داند — این تست همان
     * پوششی است که در بازبینی قبلی این Slice به‌صورت غیرمستقیم (فقط از
     * طریق AdvertisementPolicyTest) ادعا شده بود، اکنون مستقیماً برای
     * همین صفحه.
     */
    public function test_super_admin_is_allowed(): void
    {
        $superAdmin = User::factory()->create();
        $superAdmin->assignRole('super_admin');

        $this->actingAs($superAdmin)->get('/admin/advertisements')->assertOk();
    }

    public function test_owner_is_allowed(): void
    {
        $owner = User::factory()->create();
        $owner->assignRole('owner');

        $this->actingAs($owner)->get('/admin/advertisements')->assertOk();
    }

    // -----------------------------------------------------------------
    // عملیات مدیریتی — رفتار AdvertisementService بدون تغییر
    // -----------------------------------------------------------------

    public function test_admin_can_approve_pending_review_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->call('approve', $advertisement->id);

        $fresh = $advertisement->fresh();
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $fresh->status);
        $this->assertSame($admin->id, $fresh->approved_by);
    }

    public function test_reject_without_reason_fails_validation_and_does_not_change_status(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->call('reject', $advertisement->id)
            ->assertHasErrors(['reject_reason_'.$advertisement->id => 'required']);

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->fresh()->status);
    }

    public function test_admin_can_reject_pending_review_advertisement_with_reason(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->set("rejectReasons.{$advertisement->id}", 'Missing route details')
            ->call('reject', $advertisement->id)
            ->assertHasNoErrors();

        $fresh = $advertisement->fresh();
        $this->assertSame(Advertisement::STATUS_REJECTED, $fresh->status);
        $this->assertSame('Missing route details', $fresh->rejection_reason);
    }

    public function test_admin_can_suspend_published_advertisement_without_a_reason(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->call('suspend', $advertisement->id)
            ->assertHasNoErrors();

        $this->assertSame(Advertisement::STATUS_SUSPENDED, $advertisement->fresh()->status);
    }

    public function test_admin_can_suspend_published_advertisement_with_a_reason(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->set("suspendReasons.{$advertisement->id}", 'Reported by another user')
            ->call('suspend', $advertisement->id)
            ->assertHasNoErrors();

        $fresh = $advertisement->fresh();
        $this->assertSame(Advertisement::STATUS_SUSPENDED, $fresh->status);
        $this->assertSame('Reported by another user', $fresh->rejection_reason);
    }

    public function test_admin_can_restore_suspended_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_SUSPENDED]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->call('restore', $advertisement->id);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    public function test_admin_can_archive_published_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->call('archive', $advertisement->id);

        $this->assertSame(Advertisement::STATUS_ARCHIVED, $advertisement->fresh()->status);
    }

    /**
     * رگرسیون — نه یک قانون تازه: تأیید یک آگهی از قبل published همچنان
     * توسط AdvertisementService::approve() رد می‌شود (بدون تغییر از Slice 2).
     */
    public function test_approving_an_already_published_advertisement_is_still_rejected_by_the_service(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        try {
            Livewire::actingAs($admin)->test(AdvertisementModeration::class)->call('approve', $advertisement->id);
            $this->fail('Expected a RuntimeException for an invalid approve transition.');
        } catch (RuntimeException) {
            // انتظار می‌رود — همان قید موجود AdvertisementService::approve().
        }

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }

    // -----------------------------------------------------------------
    // محافظت در برابر دستکاری
    // -----------------------------------------------------------------

    public function test_manipulated_status_and_approved_by_properties_have_no_effect(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        $component = Livewire::actingAs($admin)->test(AdvertisementModeration::class);

        // Component ندارد Property عمومی status/approved_by/user_id — این
        // تلاش صرفاً یک Property پویا/بی‌اثر می‌سازد که هیچ متد Action ای
        // هرگز از آن نمی‌خواند (رجوع به docblock AdvertisementModeration).
        try {
            $component->set('status', Advertisement::STATUS_PUBLISHED);
            $component->set('approved_by', 999999);
            $component->set('user_id', 999999);
        } catch (\Throwable) {
            // انتظار می‌رود: Livewire ممکن است این Property های ناموجود را رد کند.
        }

        $component->call('approve', $advertisement->id);

        $fresh = $advertisement->fresh();
        $this->assertSame(Advertisement::STATUS_PUBLISHED, $fresh->status);
        $this->assertSame($admin->id, $fresh->approved_by);
    }

    // -----------------------------------------------------------------
    // فیلترها — کاملاً از AdvertisementQueryService
    // -----------------------------------------------------------------

    public function test_filters_by_status(): void
    {
        $admin = $this->makeAdmin();
        Advertisement::factory()->create(['title' => 'Pending Ad', 'status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->published()->create(['title' => 'Published Ad']);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->set('status', Advertisement::STATUS_PENDING_REVIEW)
            ->assertSee('Pending Ad')
            ->assertDontSee('Published Ad');
    }

    public function test_filters_by_type(): void
    {
        $admin = $this->makeAdmin();
        Advertisement::factory()->published()->cargo()->create(['title' => 'Cargo Ad']);
        Advertisement::factory()->published()->traveler()->create(['title' => 'Traveler Ad']);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->set('type', Advertisement::TYPE_TRAVELER)
            ->assertSee('Traveler Ad')
            ->assertDontSee('Cargo Ad');
    }

    public function test_filters_by_origin_and_destination(): void
    {
        $admin = $this->makeAdmin();
        Advertisement::factory()->published()->create([
            'title' => 'Vancouver Ad', 'origin_country' => 'CA', 'origin_city' => 'Vancouver',
            'destination_country' => 'IR', 'destination_city' => 'Tehran',
        ]);
        Advertisement::factory()->published()->create([
            'title' => 'Sydney Ad', 'origin_country' => 'AU', 'origin_city' => 'Sydney',
            'destination_country' => 'AU', 'destination_city' => 'Melbourne',
        ]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->set('originCountry', 'AU')
            ->assertSee('Sydney Ad')
            ->assertDontSee('Vancouver Ad');
    }

    public function test_filters_by_keyword(): void
    {
        $admin = $this->makeAdmin();
        Advertisement::factory()->published()->create(['title' => 'Vancouver to Tehran cargo run']);
        Advertisement::factory()->published()->create(['title' => 'Unrelated ad', 'description' => 'Unrelated too']);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->set('keyword', 'Tehran')
            ->assertSee('Vancouver to Tehran cargo run')
            ->assertDontSee('Unrelated ad');
    }

    public function test_pending_travelers_quick_filter(): void
    {
        $admin = $this->makeAdmin();
        Advertisement::factory()->traveler()->create(['title' => 'Pending Traveler Ad']);
        Advertisement::factory()->cargo()->published()->create(['title' => 'Published Cargo Ad']);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->call('filterPendingTravelers')
            ->assertSee('Pending Traveler Ad')
            ->assertDontSee('Published Cargo Ad');
    }

    public function test_pagination_when_enough_advertisements_exist(): void
    {
        $admin = $this->makeAdmin();

        for ($i = 1; $i <= 16; $i++) {
            Advertisement::factory()->published()->create([
                'title' => "Ad number {$i}",
                'created_at' => now()->subMinutes($i),
            ]);
        }

        $component = Livewire::actingAs($admin)->test(AdvertisementModeration::class);

        $component->assertSee('Ad number 1')->assertDontSee('Ad number 16');
        $component->call('gotoPage', 2)->assertSee('Ad number 16');
    }

    // -----------------------------------------------------------------
    // دیدپذیری — رگرسیون (بدون تغییر در قوانین موجود)
    // -----------------------------------------------------------------

    public function test_suspended_advertisement_is_not_publicly_visible_after_action(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)->call('suspend', $advertisement->id);

        $this->assertFalse($advertisement->fresh()->isPubliclyVisible());
    }

    public function test_rejected_advertisement_is_not_publicly_visible_after_action(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->set("rejectReasons.{$advertisement->id}", 'reason')
            ->call('reject', $advertisement->id);

        $this->assertFalse($advertisement->fresh()->isPubliclyVisible());
    }

    public function test_archived_advertisement_is_not_publicly_visible_after_action(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)->call('archive', $advertisement->id);

        $this->assertFalse($advertisement->fresh()->isPubliclyVisible());
    }

    public function test_approved_advertisement_becomes_publicly_visible(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)->call('approve', $advertisement->id);

        $this->assertTrue($advertisement->fresh()->isPubliclyVisible());
    }

    // -----------------------------------------------------------------
    // Audit Log — بدون تغییر در گردش‌کار مرکزی موجود
    // -----------------------------------------------------------------

    public function test_audit_log_entry_is_created_for_approve(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)->call('approve', $advertisement->id);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'advertisement.approved',
            'subject_id' => $advertisement->id,
        ]);
    }

    public function test_audit_log_entry_is_created_for_reject(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->traveler()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->set("rejectReasons.{$advertisement->id}", 'reason')
            ->call('reject', $advertisement->id);

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'advertisement.rejected',
            'subject_id' => $advertisement->id,
        ]);
    }

    // -----------------------------------------------------------------
    // پیوند ناوبری
    // -----------------------------------------------------------------

    public function test_nav_link_appears_for_authorized_admin(): void
    {
        $admin = $this->makeAdmin();

        $response = $this->actingAs($admin)->get('/admin');

        $response->assertOk();
        $response->assertSee(route('admin.advertisements'), false);
    }

    public function test_nav_link_does_not_appear_for_moderator_without_permission(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();

        $response = $this->actingAs($moderator)->get('/admin');

        $response->assertOk();
        $response->assertDontSee(route('admin.advertisements'), false);
    }

    // -----------------------------------------------------------------
    // معماری — بدون تکرار قانون کسب‌وکار در لایه UI
    // -----------------------------------------------------------------

    public function test_moderation_component_does_not_mutate_the_model_directly(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/AdvertisementModeration.php'));

        $this->assertStringNotContainsString('Advertisement::create(', $source);
        $this->assertStringNotContainsString('new Advertisement(', $source);
        $this->assertStringNotContainsString('$advertisement->save(', $source);
        $this->assertStringNotContainsString('$advertisement->update(', $source);
        $this->assertStringNotContainsString('$advertisement->status =', $source);
        $this->assertStringNotContainsString('->approved_by =', $source);

        $this->assertStringContainsString('AdvertisementService::class)->approve(', $source);
        $this->assertStringContainsString('AdvertisementService::class)->reject(', $source);
        $this->assertStringContainsString('AdvertisementService::class)->suspend(', $source);
        $this->assertStringContainsString('AdvertisementService::class)->restore(', $source);
        $this->assertStringContainsString('AdvertisementService::class)->archive(', $source);
    }

    public function test_moderation_component_has_no_meta_json_property(): void
    {
        $source = file_get_contents(app_path('Http/Livewire/Admin/AdvertisementModeration.php'));

        $this->assertStringNotContainsString('$meta_json', $source);
    }

    // -----------------------------------------------------------------
    // Phase 17A — display-only Telegram publication panel
    // -----------------------------------------------------------------

    public function test_an_active_telegram_publication_is_shown(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 4531,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->assertSee(__('admin.advertisements_telegram_destination_group'))
            ->assertSee(__('admin.advertisements_telegram_status_sent'))
            ->assertSee('#4531')
            ->assertDontSee(__('admin.advertisements_telegram_empty'));
    }

    public function test_a_retracted_telegram_publication_shows_its_retracted_at_timestamp(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'channel',
            'event' => 'published',
            'chat_id' => -1002,
            'telegram_message_id' => 4567,
            'status' => AdvertisementTelegramPublication::STATUS_RETRACTED,
            'retracted_at' => now(),
        ]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->assertSee(__('admin.advertisements_telegram_destination_channel'))
            ->assertSee(__('admin.advertisements_telegram_status_retracted'))
            ->assertSee(__('admin.advertisements_telegram_retracted_at'))
            ->assertSee('#4567');
    }

    public function test_an_advertisement_with_no_publications_shows_the_empty_state(): void
    {
        $admin = $this->makeAdmin();
        Advertisement::factory()->published()->create();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->assertSee(__('admin.advertisements_telegram_empty'));
    }

    public function test_multiple_publication_rows_for_one_advertisement_are_all_shown(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 111,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'channel',
            'event' => 'published',
            'chat_id' => -1002,
            'telegram_message_id' => 222,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->assertSee('#111')
            ->assertSee('#222');
    }

    /**
     * The internal Telegram chat_id (a semi-sensitive routing identifier,
     * distinct from the message id) must never reach this staff-facing
     * view — only destination label/status/timestamps/message id.
     */
    public function test_the_raw_chat_id_is_never_displayed(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1009999,
            'telegram_message_id' => 4531,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->assertDontSee('-1009999');
    }

    // -----------------------------------------------------------------
    // Phase 17D — manual Telegram retract/retry (cleanup-only)
    // -----------------------------------------------------------------

    public function test_retract_button_is_shown_for_an_inactive_advertisement_with_a_sent_publication(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 4531,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->assertSee(__('admin.advertisements_telegram_retract_action'));
    }

    public function test_retract_button_is_not_shown_for_a_still_published_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 4531,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->assertDontSee(__('admin.advertisements_telegram_retract_action'));
    }

    public function test_retract_button_is_not_shown_when_nothing_is_eligible(): void
    {
        $admin = $this->makeAdmin();
        Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->assertDontSee(__('admin.advertisements_telegram_retract_action'));
    }

    public function test_admin_can_manually_retract_telegram_publications_for_an_inactive_advertisement(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 4531,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);
        Queue::fake();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->call('retractTelegramPublications', $advertisement->id);

        Queue::assertPushed(fn (RetractAdvertisementTelegramPublicationsJob $job) => $job->advertisementId === $advertisement->id);
        $this->assertSame(
            1,
            AdminAuditLog::where('action', 'advertisement.telegram_retraction_requested')->where('subject_id', $advertisement->id)->count()
        );
    }

    public function test_manually_retracting_a_still_published_advertisement_is_denied(): void
    {
        $admin = $this->makeAdmin();
        $advertisement = Advertisement::factory()->published()->create();
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 4531,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);
        Queue::fake();

        Livewire::actingAs($admin)->test(AdvertisementModeration::class)
            ->call('retractTelegramPublications', $advertisement->id)
            ->assertForbidden();

        Queue::assertNotPushed(RetractAdvertisementTelegramPublicationsJob::class);
    }

    public function test_moderator_without_permission_cannot_manually_retract_via_the_component(): void
    {
        $moderator = $this->makeModeratorWithoutPermission();
        $advertisement = Advertisement::factory()->create(['status' => Advertisement::STATUS_ARCHIVED]);
        AdvertisementTelegramPublication::create([
            'advertisement_id' => $advertisement->id,
            'destination' => 'group',
            'event' => 'published',
            'chat_id' => -1001,
            'telegram_message_id' => 4531,
            'status' => AdvertisementTelegramPublication::STATUS_SENT,
        ]);

        // A moderator without the manage-advertisements permission cannot
        // even mount this component (viewAnyStatus() denies it first) —
        // confirms the action-level ability is never the only thing
        // standing between this moderator and the page.
        $this->actingAs($moderator)->get('/admin/advertisements')->assertForbidden();
    }
}
