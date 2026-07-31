<?php

namespace Tests\Feature\RateLimiting;

use App\Enums\ReportCategory;
use App\Http\Livewire\Advertisements\Show as AdvertisementShow;
use App\Http\Livewire\Interactions\MyInteractions;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15D-B — server-side rate limiting for Contact Request submission
 * (App\Http\Livewire\Advertisements\Show::requestContact()) and Report
 * submission (Show::submitAdvertisementReport()/submitUserReport(), and
 * App\Http\Livewire\Interactions\MyInteractions::reportInteraction()).
 *
 * Every limiter here is the existing project-wide
 * App\Http\Concerns\RateLimitsSensitiveActions trait (already used by
 * requestContact()/submitAdvertisementReport()/submitUserReport() since
 * Phase 13B/15B-B1) — this Phase's only code change is applying that same
 * trait to reportInteraction(), the one Report-submission surface that
 * previously had none. No parallel rate-limiting mechanism is introduced.
 *
 * Business-rule coverage (eligibility, duplicate prevention, privacy) is
 * NOT re-tested here beyond confirming it still works alongside the
 * limiter — the exhaustive rule-level coverage already lives in
 * tests/Feature/ContactRequest/ContactRequestServiceTest.php and
 * tests/Feature/Report/{ReportServiceTest,ReportUiTest}.php.
 */
class SubmissionRateLimitTest extends TestCase
{
    use RefreshDatabase;

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function publishedAdvertisement(?User $owner = null): Advertisement
    {
        return Advertisement::factory()->for($owner ?? $this->activeUser())->published()->create();
    }

    private function interactionFor(User $owner, User $requester): Interaction
    {
        return Interaction::factory()->create([
            'owner_id' => $owner->id,
            'requester_id' => $requester->id,
        ]);
    }

    // -----------------------------------------------------------------
    // Contact Request — normal submission still succeeds
    // -----------------------------------------------------------------

    public function test_a_normal_contact_request_submission_succeeds(): void
    {
        $requester = $this->activeUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('contact_requests', [
            'advertisement_id' => $advertisement->id,
            'requester_id' => $requester->id,
        ]);
    }

    // -----------------------------------------------------------------
    // Contact Request — repeated rapid submissions are rate-limited
    // -----------------------------------------------------------------

    public function test_repeated_rapid_contact_request_submissions_are_rate_limited(): void
    {
        $requester = $this->activeUser();
        $advertisements = Advertisement::factory()->count(6)->published()->create();

        foreach ($advertisements->take(5) as $advertisement) {
            Livewire::actingAs($requester)
                ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
                ->call('requestContact')
                ->assertHasNoErrors();
        }

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisements->last()])
            ->call('requestContact')
            ->assertHasErrors(['rate_limit']);

        $this->assertSame(5, ContactRequest::where('requester_id', $requester->id)->count());
    }

    // -----------------------------------------------------------------
    // Report — normal submission still succeeds
    // -----------------------------------------------------------------

    public function test_a_normal_report_submission_succeeds(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interactionFor($owner, $requester);

        Livewire::actingAs($requester)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interaction->id}", ReportCategory::Fraud->value)
            ->call('reportInteraction', $interaction->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $requester->id,
            'reportable_id' => $interaction->id,
            'category' => 'fraud',
            'status' => 'open',
        ]);
    }

    // -----------------------------------------------------------------
    // Report — repeated rapid submissions are rate-limited
    // -----------------------------------------------------------------

    public function test_repeated_rapid_report_submissions_are_rate_limited(): void
    {
        $reporter = $this->activeUser();
        $interactions = collect(range(1, 11))->map(
            fn () => $this->interactionFor($this->activeUser(), $reporter)
        );

        foreach ($interactions->take(10) as $interaction) {
            Livewire::actingAs($reporter)
                ->test(MyInteractions::class)
                ->set("reportCategories.{$interaction->id}", ReportCategory::Abuse->value)
                ->call('reportInteraction', $interaction->id)
                ->assertHasNoErrors();
        }

        Livewire::actingAs($reporter)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interactions->last()->id}", ReportCategory::Abuse->value)
            ->call('reportInteraction', $interactions->last()->id)
            ->assertHasErrors(['rate_limit']);

        $this->assertSame(10, Report::where('reporter_id', $reporter->id)->count());
    }

    // -----------------------------------------------------------------
    // Different authenticated users do not share the same limit
    // -----------------------------------------------------------------

    public function test_different_users_do_not_share_the_same_contact_request_limit(): void
    {
        $userA = $this->activeUser();
        $userB = $this->activeUser();
        $advertisementsForA = Advertisement::factory()->count(5)->published()->create();
        $advertisementForB = $this->publishedAdvertisement();

        foreach ($advertisementsForA as $advertisement) {
            Livewire::actingAs($userA)
                ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
                ->call('requestContact')
                ->assertHasNoErrors();
        }

        // User A is now exhausted; a fresh user must still succeed immediately.
        Livewire::actingAs($userB)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisementForB])
            ->call('requestContact')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('contact_requests', [
            'advertisement_id' => $advertisementForB->id,
            'requester_id' => $userB->id,
        ]);
    }

    public function test_different_users_do_not_share_the_same_report_limit(): void
    {
        $reporterA = $this->activeUser();
        $reporterB = $this->activeUser();
        $interactionsForA = collect(range(1, 10))->map(
            fn () => $this->interactionFor($this->activeUser(), $reporterA)
        );
        $interactionForB = $this->interactionFor($this->activeUser(), $reporterB);

        foreach ($interactionsForA as $interaction) {
            Livewire::actingAs($reporterA)
                ->test(MyInteractions::class)
                ->set("reportCategories.{$interaction->id}", ReportCategory::Abuse->value)
                ->call('reportInteraction', $interaction->id)
                ->assertHasNoErrors();
        }

        // Reporter A is now exhausted; a different user must still succeed immediately.
        Livewire::actingAs($reporterB)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interactionForB->id}", ReportCategory::Abuse->value)
            ->call('reportInteraction', $interactionForB->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $reporterB->id,
            'reportable_id' => $interactionForB->id,
        ]);
    }

    // -----------------------------------------------------------------
    // Authorization and duplicate-report protections still work
    // -----------------------------------------------------------------

    public function test_non_participant_is_still_blocked_from_reporting_an_interaction(): void
    {
        $interaction = Interaction::factory()->create();
        $outsider = $this->activeUser();

        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);

        Livewire::actingAs($outsider)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interaction->id}", ReportCategory::Abuse->value)
            ->call('reportInteraction', $interaction->id);

        $this->assertSame(0, Report::count());
    }

    public function test_a_duplicate_open_report_is_still_rejected_within_the_rate_limit_budget(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = $this->interactionFor($owner, $requester);

        Livewire::actingAs($requester)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interaction->id}", ReportCategory::Abuse->value)
            ->call('reportInteraction', $interaction->id)
            ->assertHasNoErrors();

        $component = Livewire::actingAs($requester)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interaction->id}", ReportCategory::Fraud->value)
            ->call('reportInteraction', $interaction->id);

        $component->assertHasErrors(['report']);
        $this->assertSame(__('reports.duplicate_open_report'), $component->errors()->first('report'));
        $this->assertSame(1, Report::where('reporter_id', $requester->id)->count());
    }

    public function test_contact_request_double_submission_still_creates_only_one_pending_request(): void
    {
        $requester = $this->activeUser();
        $advertisement = $this->publishedAdvertisement();

        $component = Livewire::actingAs($requester)->test(AdvertisementShow::class, ['advertisement' => $advertisement]);
        $component->call('requestContact');
        $component->call('requestContact');

        $this->assertSame(
            1,
            ContactRequest::where('advertisement_id', $advertisement->id)->where('requester_id', $requester->id)->count()
        );
    }

    // -----------------------------------------------------------------
    // Privacy — no sensitive value in the rate-limit message or key
    // -----------------------------------------------------------------

    public function test_the_rate_limit_message_never_contains_sensitive_information(): void
    {
        $requester = $this->activeUser();
        $requester->phone = '+16045550199';
        $requester->telegram_username = 'requester_telegram';
        $requester->save();
        $advertisements = Advertisement::factory()->count(6)->published()->create();

        foreach ($advertisements->take(5) as $advertisement) {
            Livewire::actingAs($requester)
                ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
                ->call('requestContact');
        }

        $result = Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisements->last()])
            ->call('requestContact');

        $result->assertHasErrors(['rate_limit']);
        $errorMessage = $result->errors()->first('rate_limit');
        $this->assertStringNotContainsString('+16045550199', $errorMessage);
        $this->assertStringNotContainsString('requester_telegram', $errorMessage);

        // Locale-agnostic: confirm the message is exactly the generic,
        // pre-existing auth.too_many_attempts_wait translation (already used
        // by every other rate-limited action in this project) rather than
        // asserting on one hardcoded locale's wording.
        preg_match('/\d+/', $errorMessage, $matches);
        $this->assertNotEmpty($matches, 'Expected the rate limit message to include a wait time.');
        $this->assertSame(__('auth.too_many_attempts_wait', ['seconds' => $matches[0]]), $errorMessage);
    }

    /**
     * The limiter key itself (App\Http\Concerns\RateLimitsSensitiveActions::
     * ensureActionIsNotRateLimited()) is built only from a literal action
     * prefix, the actor's numeric id, and the request IP — never phone,
     * Telegram username, passport data, or a verification document. This
     * asserts that contract directly against the cache store's own key
     * space rather than only inferring it from behavior above.
     */
    public function test_the_limiter_cache_key_contains_no_sensitive_value(): void
    {
        $requester = $this->activeUser();
        $requester->phone = '+16045550199';
        $requester->telegram_username = 'requester_telegram';
        $requester->save();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($requester)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('requestContact');

        $expectedKey = 'contact_request:'.$requester->id.'|'.request()->ip();
        $this->assertTrue(\Illuminate\Support\Facades\RateLimiter::attempts($expectedKey) > 0);
        $this->assertStringNotContainsString('+16045550199', $expectedKey);
        $this->assertStringNotContainsString('requester_telegram', $expectedKey);
    }
}
