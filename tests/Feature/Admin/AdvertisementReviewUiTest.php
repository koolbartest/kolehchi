<?php

namespace Tests\Feature\Admin;

use App\Http\Livewire\Admin\AdvertisementReview;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use App\Models\User;
use App\Services\AdvertisementService;
use App\Services\TravelerVerificationDocumentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

/**
 * Kolehchi traveler-review — new admin advertisement detail page
 * (App\Http\Livewire\Admin\AdvertisementReview), reachable from
 * AdvertisementModeration by clicking any advertisement's title. Covers
 * the required admin flow end-to-end: opening a pending traveler
 * advertisement, sending a document request, requesting resubmission of a
 * specific document, and the Approve button/action staying blocked until
 * all 4 documents exist.
 */
class AdvertisementReviewUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Storage::fake('local');
    }

    private function makeModerator(): User
    {
        $moderator = User::factory()->create();
        $moderator->assignRole('moderator');
        $moderator->givePermissionTo('manage-advertisements');
        $moderator->givePermissionTo('approve-traveler-verifications');

        return $moderator;
    }

    private function makeOwner(): User
    {
        $owner = User::factory()->create();
        $owner->assignRole('user');

        return $owner;
    }

    private function travelerAd(User $owner): Advertisement
    {
        return app(AdvertisementService::class)->create($owner, [
            'type' => Advertisement::TYPE_TRAVELER,
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
            'travel_date' => now()->addDays(10)->toDateString(),
            'title' => 'Traveler ad',
            'description' => 'Test description',
            'price' => 0,
            'currency' => 'CAD',
            'meta_json' => [],
        ]);
    }

    public function test_plain_user_cannot_open_the_advertisement_detail_page(): void
    {
        $owner = $this->makeOwner();
        $advertisement = $this->travelerAd($owner);

        $this->actingAs($owner)->get(route('admin.advertisements.show', $advertisement))->assertForbidden();
    }

    public function test_moderator_can_open_a_pending_traveler_advertisement_detail_page(): void
    {
        $owner = $this->makeOwner();
        $moderator = $this->makeModerator();
        $advertisement = $this->travelerAd($owner);

        $this->actingAs($moderator)->get(route('admin.advertisements.show', $advertisement))
            ->assertOk()
            ->assertSeeText('Traveler ad');
    }

    public function test_admin_can_send_a_document_request_from_the_advertisement_page(): void
    {
        $owner = $this->makeOwner();
        $moderator = $this->makeModerator();
        $advertisement = $this->travelerAd($owner);

        Livewire::actingAs($moderator)->test(AdvertisementReview::class, ['advertisement' => $advertisement])
            ->set('adminMessage', 'Please upload your travel documents.')
            ->call('sendDocumentRequest')
            ->assertHasNoErrors();

        $verification = TravelerVerification::query()->where('advertisement_id', $advertisement->id)->first();

        $this->assertNotNull($verification);
        $this->assertSame('Please upload your travel documents.', $verification->document_admin_message);
        $this->assertSame(TravelerVerification::DOCUMENT_STATUS_AWAITING_DOCUMENTS, $verification->document_status);
    }

    public function test_admin_can_request_resubmission_of_a_specific_document_from_the_advertisement_page(): void
    {
        $owner = $this->makeOwner();
        $moderator = $this->makeModerator();
        $advertisement = $this->travelerAd($owner);

        $verification = app(TravelerVerificationDocumentService::class)->ensureVerificationForAdvertisement($moderator, $advertisement);

        Livewire::actingAs($moderator)->test(AdvertisementReview::class, ['advertisement' => $advertisement])
            ->set('resubmissionMessage', 'The ticket confirmation is unreadable.')
            ->set('resubmissionTypes', [TravelerVerificationDocument::TYPE_CONFIRMED_TICKET])
            ->call('requestResubmission')
            ->assertHasNoErrors();

        $this->assertSame(
            TravelerVerification::DOCUMENT_STATUS_RESUBMISSION_REQUESTED,
            $verification->fresh()->document_status,
        );
    }

    public function test_approve_is_blocked_until_all_four_documents_exist_once_review_has_started(): void
    {
        $owner = $this->makeOwner();
        $moderator = $this->makeModerator();
        $advertisement = $this->travelerAd($owner);

        $documentService = app(TravelerVerificationDocumentService::class);
        $verification = $documentService->ensureVerificationForAdvertisement($moderator, $advertisement);
        $documentService->requestDocuments($moderator, $verification, 'Please upload your travel documents.');

        try {
            Livewire::actingAs($moderator)->test(AdvertisementReview::class, ['advertisement' => $advertisement])
                ->call('approve');
            $this->fail('Expected a RuntimeException because the 4 required documents are not on file.');
        } catch (RuntimeException) {
            // Expected — AdvertisementService::approve()'s new document-completeness guard.
        }

        $this->assertSame(Advertisement::STATUS_PENDING_REVIEW, $advertisement->fresh()->status);

        foreach (TravelerVerificationDocument::TYPES as $type) {
            $documentService->upload($owner, $verification, $type, UploadedFile::fake()->image("{$type}.jpg"));
        }

        Livewire::actingAs($moderator)->test(AdvertisementReview::class, ['advertisement' => $advertisement])
            ->call('approve')
            ->assertHasNoErrors();

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $advertisement->fresh()->status);
    }
}
