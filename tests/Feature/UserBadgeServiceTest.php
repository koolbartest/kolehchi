<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\UserBadgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * پوشش App\Services\UserBadgeService — نشان‌های سیستمی، هرگز
 * کاربر-قابل‌انتخاب. هر سه قاعده اینجا مستقیماً روی Service تست می‌شوند
 * (نه از طریق UI)، دقیقاً طبق همان تصمیم محصول تأییدشده در بازبینی
 * معماری.
 */
class UserBadgeServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): UserBadgeService
    {
        return app(UserBadgeService::class);
    }

    // -------------------------------------------------------------
    // مسافر تأییدشده
    // -------------------------------------------------------------

    public function test_user_with_a_currently_valid_approved_verification_gets_the_badge(): void
    {
        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->approved()->create();

        $this->assertTrue($this->service()->hasTripApprovedTravelerBadge($user));
        $this->assertContains(UserBadgeService::TRIP_APPROVED_TRAVELER, $this->service()->badgesFor($user));
    }

    public function test_user_with_an_expired_verification_does_not_get_the_badge(): void
    {
        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->expired()->create();

        $this->assertFalse($this->service()->hasTripApprovedTravelerBadge($user));
        $this->assertNotContains(UserBadgeService::TRIP_APPROVED_TRAVELER, $this->service()->badgesFor($user));
    }

    /**
     * قرارداد محصول تأییدشده: تأیید در گذشته کافی نیست — حتی اگر ستون
     * status هنوز واقعاً «approved» باشد (Sweep Command هنوز آن را به
     * expired تبدیل نکرده)، اگر پنجرهٔ اعتبار (flight_date + یک روز)
     * گذشته باشد، نشان داده نمی‌شود.
     */
    public function test_approved_verification_past_its_active_window_does_not_get_the_badge(): void
    {
        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->approved()->create([
            'flight_date' => now()->subDays(5)->toDateString(),
        ]);

        $this->assertFalse($this->service()->hasTripApprovedTravelerBadge($user));
    }

    public function test_user_with_only_a_pending_verification_does_not_get_the_badge(): void
    {
        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->create();

        $this->assertFalse($this->service()->hasTripApprovedTravelerBadge($user));
    }

    public function test_user_with_a_rejected_verification_does_not_get_the_badge(): void
    {
        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->rejected()->create();

        $this->assertFalse($this->service()->hasTripApprovedTravelerBadge($user));
    }

    public function test_user_with_a_cancelled_verification_does_not_get_the_badge(): void
    {
        $user = User::factory()->create();
        TravelerVerification::factory()->for($user)->cancelled()->create();

        $this->assertFalse($this->service()->hasTripApprovedTravelerBadge($user));
    }

    public function test_user_with_no_verification_at_all_does_not_get_the_badge(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($this->service()->hasTripApprovedTravelerBadge($user));
    }

    // -------------------------------------------------------------
    // عضو باسابقه — آستانهٔ تأییدشده: ۶ ماه
    // -------------------------------------------------------------

    public function test_account_younger_than_six_months_does_not_get_veteran_badge(): void
    {
        $user = User::factory()->create(['created_at' => now()->subMonths(6)->addDay()]);

        $this->assertFalse($this->service()->hasVeteranMemberBadge($user));
    }

    public function test_account_exactly_six_months_old_gets_veteran_badge(): void
    {
        $user = User::factory()->create(['created_at' => now()->subMonths(6)]);

        $this->assertTrue($this->service()->hasVeteranMemberBadge($user));
    }

    public function test_account_older_than_six_months_gets_veteran_badge(): void
    {
        $user = User::factory()->create(['created_at' => now()->subMonths(7)]);

        $this->assertTrue($this->service()->hasVeteranMemberBadge($user));
        $this->assertContains(UserBadgeService::VETERAN_MEMBER, $this->service()->badgesFor($user));
    }

    // -------------------------------------------------------------
    // عضو فعال — آستانهٔ تأییدشده: حداقل ۳ آگهی منتشرشدهٔ معتبر
    // -------------------------------------------------------------

    public function test_fewer_than_three_published_ads_does_not_get_active_badge(): void
    {
        $user = User::factory()->create();
        Advertisement::factory()->for($user)->published()->count(2)->create();

        $this->assertFalse($this->service()->hasActiveMemberBadge($user));
    }

    public function test_at_least_three_published_ads_gets_active_badge(): void
    {
        $user = User::factory()->create();
        Advertisement::factory()->for($user)->published()->count(3)->create();

        $this->assertTrue($this->service()->hasActiveMemberBadge($user));
        $this->assertContains(UserBadgeService::ACTIVE_MEMBER, $this->service()->badgesFor($user));
    }

    /**
     * پیش‌نویس (pending_review)، ردشده، تعلیق‌شده، آرشیوشده، منقضی‌شده، و
     * حذف‌نرم‌شده هیچ‌کدام نباید در شمارش دخیل باشند — دقیقاً همان تعریف
     * موجود Advertisement::scopePubliclyVisible()، بدون هیچ وضعیت تازهٔ
     * حدس‌زده‌شده.
     */
    public function test_draft_rejected_and_other_non_published_ads_do_not_count_toward_active_badge(): void
    {
        $user = User::factory()->create();
        Advertisement::factory()->for($user)->published()->count(2)->create();
        Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);
        Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_REJECTED]);
        Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_SUSPENDED]);
        Advertisement::factory()->for($user)->create(['status' => Advertisement::STATUS_ARCHIVED]);
        Advertisement::factory()->for($user)->expired()->create();
        Advertisement::factory()->for($user)->published()->create()->delete();

        // فقط ۲ آگهی واقعاً منتشرشده وجود دارد — هنوز به آستانهٔ ۳ نرسیده.
        $this->assertFalse($this->service()->hasActiveMemberBadge($user));

        Advertisement::factory()->for($user)->published()->create();

        $this->assertTrue($this->service()->hasActiveMemberBadge($user));
    }

    // -------------------------------------------------------------
    // badgesFor() — سقف ۳ نشان و ترتیب پایدار
    // -------------------------------------------------------------

    public function test_badges_for_returns_all_three_identifiers_when_every_criterion_is_met(): void
    {
        $user = User::factory()->create(['created_at' => now()->subMonths(7)]);
        TravelerVerification::factory()->for($user)->approved()->create();
        Advertisement::factory()->for($user)->published()->count(3)->create();

        $badges = $this->service()->badgesFor($user);

        $this->assertCount(3, $badges);
        $this->assertSame(
            [UserBadgeService::TRIP_APPROVED_TRAVELER, UserBadgeService::VETERAN_MEMBER, UserBadgeService::ACTIVE_MEMBER],
            $badges
        );
    }

    public function test_badges_for_returns_empty_array_when_no_criteria_are_met(): void
    {
        $user = User::factory()->create();

        $this->assertSame([], $this->service()->badgesFor($user));
    }
}
