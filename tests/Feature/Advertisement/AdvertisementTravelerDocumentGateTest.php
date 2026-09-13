<?php

namespace Tests\Feature\Advertisement;

use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use App\Models\User;
use App\Services\AdvertisementService;
use App\Services\TravelerVerificationDocumentService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use RuntimeException;
use Tests\TestCase;

/**
 * Kolehchi traveler-review — covers the new document-completeness gate
 * inside AdvertisementService::approve() (see that method's docblock):
 * once an admin has started the document-request workflow for a specific
 * traveler advertisement (document_status becomes non-null), approve()
 * must refuse until all 4 required documents are on file for the linked
 * TravelerVerification — for both Canada→Iran and Iran→Canada routes —
 * and must succeed once all 4 exist, still going through
 * AdvertisementService::approve() itself (never bypassed).
 */
class AdvertisementTravelerDocumentGateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function makeUser(): User
    {
        $user = User::factory()->create();
        $user->assignRole('user');

        return $user;
    }

    /**
     * Needs both AdvertisementPolicy::canModerate() and
     * TravelerVerificationPolicy::canModerate(), since this actor both
     * approves the advertisement and drives the document-review workflow
     * in these tests.
     *
     * Kolehchi production-baseline note: this baseline's
     * AdvertisementPolicy::canModerate() requires role `admin` PLUS the
     * explicit `manage-advertisements` permission (stricter than
     * koolbarvancouver, where role `admin` alone is sufficient there) —
     * see App\Support\AdminPermissions/AdminScope. TravelerVerificationPolicy::
     * canModerate() is unchanged: role `admin` alone is still deliberately
     * NOT enough there, so `approve-traveler-verifications` is still
     * required too.
     */
    private function makeAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $admin->givePermissionTo('manage-advertisements');
        $admin->givePermissionTo('approve-traveler-verifications');

        return $admin;
    }

    private function travelerAdData(array $overrides = []): array
    {
        return array_merge([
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
        ], $overrides);
    }

    private function startDocumentReview(User $admin, Advertisement $advertisement): TravelerVerification
    {
        $documentService = app(TravelerVerificationDocumentService::class);
        $verification = $documentService->ensureVerificationForAdvertisement($admin, $advertisement);
        $documentService->requestDocuments($admin, $verification, 'Please upload your travel documents.');

        return $verification->fresh();
    }

    private function uploadDocument(User $owner, TravelerVerification $verification, string $type): void
    {
        app(TravelerVerificationDocumentService::class)->upload(
            $owner,
            $verification,
            $type,
            UploadedFile::fake()->image("{$type}.jpg"),
        );
    }

    public function test_canada_to_iran_traveler_advertisement_cannot_be_approved_without_all_four_documents(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();

        $advertisement = app(AdvertisementService::class)->create($owner, $this->travelerAdData([
            'origin_country' => 'CA',
            'origin_city' => 'Vancouver',
            'destination_country' => 'IR',
            'destination_city' => 'Tehran',
        ]));

        $verification = $this->startDocumentReview($admin, $advertisement);

        // Only 2 of the 4 required documents uploaded.
        $this->uploadDocument($owner, $verification, TravelerVerificationDocument::TYPE_IDENTITY_CARD_1);
        $this->uploadDocument($owner, $verification, TravelerVerificationDocument::TYPE_IDENTITY_CARD_2);

        $this->expectException(RuntimeException::class);

        app(AdvertisementService::class)->approve($admin, $advertisement->fresh());
    }

    public function test_iran_to_canada_traveler_advertisement_cannot_be_approved_without_all_four_documents(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();

        $advertisement = app(AdvertisementService::class)->create($owner, $this->travelerAdData([
            'origin_country' => 'IR',
            'origin_city' => 'Tehran',
            'destination_country' => 'CA',
            'destination_city' => 'Vancouver',
        ]));

        $verification = $this->startDocumentReview($admin, $advertisement);

        // No documents uploaded at all.
        $this->expectException(RuntimeException::class);

        app(AdvertisementService::class)->approve($admin, $advertisement->fresh());
    }

    public function test_traveler_advertisement_can_be_approved_once_all_four_documents_are_uploaded(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();

        $advertisement = app(AdvertisementService::class)->create($owner, $this->travelerAdData());

        $verification = $this->startDocumentReview($admin, $advertisement);

        foreach (TravelerVerificationDocument::TYPES as $type) {
            $this->uploadDocument($owner, $verification, $type);
        }

        $this->assertTrue($verification->fresh()->hasAllRequiredDocuments());

        $approved = app(AdvertisementService::class)->approve($admin, $advertisement->fresh());

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $approved->status);
    }

    /**
     * Regression guard for backward compatibility: an advertisement whose
     * document review was never started (document_status stays NULL) must
     * approve exactly as it did before this feature existed.
     */
    public function test_traveler_advertisement_without_a_started_document_review_can_still_be_approved(): void
    {
        $owner = $this->makeUser();
        $admin = $this->makeAdmin();

        $advertisement = app(AdvertisementService::class)->create($owner, $this->travelerAdData());

        $approved = app(AdvertisementService::class)->approve($admin, $advertisement);

        $this->assertSame(Advertisement::STATUS_PUBLISHED, $approved->status);
    }
}
