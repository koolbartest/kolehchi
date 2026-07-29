<?php

namespace Tests\Feature\Report;

use App\Http\Livewire\Advertisements\Show as AdvertisementShow;
use App\Http\Livewire\Interactions\MyInteractions;
use App\Models\Advertisement;
use App\Models\Interaction;
use App\Models\Report;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Phase 15B-B1 — user-facing Report submission from the three approved
 * surfaces: Advertisement detail (report the advertisement, and separately
 * report its owner) and My Interactions (report an interaction). Every test
 * here exercises the Livewire Component's delegation to
 * App\Services\ReportService::submit() — the exhaustive rule-level coverage
 * (duplicate handling, standing checks, validation limits, privacy) already
 * lives in tests/Feature/Report/ReportServiceTest.php; this file only
 * confirms the UI correctly calls, and correctly reacts to, that Service.
 */
class ReportUiTest extends TestCase
{
    use RefreshDatabase;

    private function activeUser(): User
    {
        return User::factory()->create();
    }

    private function publishedAdvertisement(?User $owner = null): Advertisement
    {
        return Advertisement::factory()->for($owner ?? User::factory()->create())->published()->create();
    }

    // -----------------------------------------------------------------
    // Report Advertisement
    // -----------------------------------------------------------------

    public function test_authenticated_non_owner_can_report_an_advertisement(): void
    {
        $reporter = $this->activeUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($reporter)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->set('adReportCategory', 'abuse')
            ->set('adReportExplanation', 'This listing looks like a scam.')
            ->call('submitAdvertisementReport')
            ->assertHasNoErrors()
            ->assertSet('adReportSubmitted', true)
            ->assertSee(__('reports.submit_success'));

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $reporter->id,
            'reportable_id' => $advertisement->id,
            'category' => 'abuse',
            'status' => 'open',
        ]);
    }

    public function test_advertisement_owner_cannot_report_their_own_advertisement(): void
    {
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);

        Livewire::actingAs($owner)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->set('adReportCategory', 'abuse')
            ->call('submitAdvertisementReport')
            ->assertHasErrors(['ad_report']);

        $this->assertSame(0, Report::count());
    }

    public function test_owner_never_sees_the_advertisement_report_button(): void
    {
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);

        Livewire::actingAs($owner)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->assertDontSee('wire:click="toggleAdReportForm"', false);
    }

    public function test_missing_category_shows_a_validation_error(): void
    {
        $reporter = $this->activeUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($reporter)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('submitAdvertisementReport')
            ->assertHasErrors(['ad_report']);

        $this->assertSame(0, Report::count());
    }

    /**
     * Simulates the realistic scenario (an earlier, already-open report
     * from a prior session/page load) rather than two calls against the
     * same live component instance — the form/error slot is only rendered
     * while $showAdReportForm is true, exactly like every other toggled
     * form in this project (dispute, reveal), so the form must be
     * explicitly opened before submitting, matching how a real user would
     * reach this state.
     */
    public function test_duplicate_open_report_for_an_advertisement_shows_a_friendly_message(): void
    {
        $reporter = $this->activeUser();
        $advertisement = $this->publishedAdvertisement();
        Report::factory()->forTarget($advertisement)->create(['reporter_id' => $reporter->id]);

        Livewire::actingAs($reporter)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->call('toggleAdReportForm')
            ->set('adReportCategory', 'fraud')
            ->call('submitAdvertisementReport')
            ->assertHasErrors(['ad_report'])
            ->assertSee(__('reports.duplicate_open_report'));

        $this->assertSame(1, Report::where('reporter_id', $reporter->id)->count());
    }

    /**
     * A non-published advertisement is not "legitimately viewable" — the
     * exact ReportPolicy::canReportAdvertisement() standing rule. mount()'s
     * pre-existing 404-for-non-visible-advertisement guard (exhaustively
     * covered for every status in
     * tests/Feature/Advertisement/AdvertisementShowUiTest.php) already
     * makes the report button unreachable for such a listing; this test
     * documents that the same guard also protects the new report surface,
     * using the project's existing real-HTTP-request 404 assertion style
     * rather than Livewire::test() (mount() aborts do not propagate as a
     * catchable exception through the Livewire test harness).
     */
    public function test_a_non_published_advertisement_is_not_reportable(): void
    {
        $advertisement = Advertisement::factory()->for(User::factory()->create())->create(['status' => Advertisement::STATUS_PENDING_REVIEW]);

        $this->get("/advertisements/{$advertisement->id}")->assertNotFound();
    }

    // -----------------------------------------------------------------
    // Report User (advertisement owner context)
    // -----------------------------------------------------------------

    public function test_authenticated_user_can_report_the_advertisement_owner(): void
    {
        $reporter = $this->activeUser();
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);

        Livewire::actingAs($reporter)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->set('userReportCategory', 'harassment')
            ->call('submitUserReport')
            ->assertHasNoErrors()
            ->assertSet('userReportSubmitted', true);

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $reporter->id,
            'reportable_id' => $owner->id,
            'category' => 'harassment',
        ]);
    }

    public function test_user_cannot_report_themselves_even_via_a_direct_call(): void
    {
        $owner = $this->activeUser();
        $advertisement = $this->publishedAdvertisement($owner);

        Livewire::actingAs($owner)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->set('userReportCategory', 'abuse')
            ->call('submitUserReport')
            ->assertHasErrors(['user_report']);

        $this->assertSame(0, Report::count());
    }

    public function test_preserves_the_entered_explanation_after_a_validation_failure(): void
    {
        $reporter = $this->activeUser();
        $advertisement = $this->publishedAdvertisement();

        Livewire::actingAs($reporter)
            ->test(AdvertisementShow::class, ['advertisement' => $advertisement])
            ->set('adReportExplanation', str_repeat('a', 2001))
            ->set('adReportCategory', 'abuse')
            ->call('submitAdvertisementReport')
            ->assertHasErrors(['ad_report'])
            ->assertSet('adReportExplanation', str_repeat('a', 2001));

        $this->assertSame(0, Report::count());
    }

    // -----------------------------------------------------------------
    // Report Interaction
    // -----------------------------------------------------------------

    public function test_participant_can_report_an_interaction(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);

        Livewire::actingAs($requester)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interaction->id}", 'fraud')
            ->set("reportExplanations.{$interaction->id}", 'Never showed up.')
            ->call('reportInteraction', $interaction->id)
            ->assertHasNoErrors();

        $this->assertDatabaseHas('reports', [
            'reporter_id' => $requester->id,
            'reportable_id' => $interaction->id,
            'category' => 'fraud',
            'status' => 'open',
        ]);
    }

    /**
     * Any Interaction status may be reported — unlike dispute(), which only
     * applies to an `active` row.
     */
    public function test_a_completed_interaction_can_still_be_reported(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->completed()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);

        Livewire::actingAs($owner)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interaction->id}", 'unsafe_behavior')
            ->call('reportInteraction', $interaction->id)
            ->assertHasNoErrors();

        $this->assertSame(1, Report::where('reportable_id', $interaction->id)->count());
    }

    public function test_non_participant_cannot_report_an_interaction(): void
    {
        $interaction = Interaction::factory()->create();
        $outsider = $this->activeUser();

        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($outsider)
            ->test(MyInteractions::class)
            ->set("reportCategories.{$interaction->id}", 'abuse')
            ->call('reportInteraction', $interaction->id);
    }

    public function test_interaction_report_requires_a_category(): void
    {
        $owner = $this->activeUser();
        $requester = $this->activeUser();
        $interaction = Interaction::factory()->create(['owner_id' => $owner->id, 'requester_id' => $requester->id]);

        Livewire::actingAs($owner)
            ->test(MyInteractions::class)
            ->call('reportInteraction', $interaction->id)
            ->assertHasErrors(['report']);

        $this->assertSame(0, Report::count());
    }
}
