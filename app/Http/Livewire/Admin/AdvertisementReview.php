<?php

namespace App\Http\Livewire\Admin;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\Advertisement;
use App\Models\TravelerVerification;
use App\Models\TravelerVerificationDocument;
use App\Services\AdvertisementService;
use App\Services\TravelerVerificationDocumentService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

/**
 * Kolehchi traveler-review — full advertisement detail page for admins,
 * added specifically so a pending traveler advertisement can be opened and
 * reviewed on its own page (see routes/web.php's docblock on the new
 * `admin.advertisements.show` route). Mirrors AdvertisementModeration's
 * exact architecture for every advertisement-level action (mount()
 * authorizes on the same `viewAnyStatus` class-level ability; every
 * mutating action does nothing itself besides validate input shape and
 * delegate to AdvertisementService, which independently re-checks
 * authorization and the transition rule — see that Service's docblock).
 *
 * The "Traveler document review" section (only rendered for
 * type===traveler) is new: its actions delegate entirely to
 * TravelerVerificationDocumentService, never touching AdvertisementService::
 * approve() or TravelerVerificationService — approving the document review
 * here only means "mark this TravelerVerification's document_status as
 * approved"; the admin must still use the ordinary Approve button above to
 * actually publish the advertisement, which AdvertisementService::approve()
 * itself will refuse until all 4 documents are on file (see that method's
 * new ensureTravelerDocumentReviewComplete() guard).
 */
class AdvertisementReview extends Component
{
    use BlocksDuringMaintenance;

    public Advertisement $advertisement;

    public ?TravelerVerification $verification = null;

    public string $rejectReason = '';

    public string $suspendReason = '';

    public string $adminMessage = '';

    public string $resubmissionMessage = '';

    /** @var array<int, string> */
    public array $resubmissionTypes = [];

    public string $rejectDocumentReason = '';

    public function mount(Advertisement $advertisement): void
    {
        Gate::authorize('viewAnyStatus', Advertisement::class);

        $this->advertisement = $advertisement->load(['user', 'telegramPublications']);

        $this->loadVerification();
    }

    public function approve(): void
    {
        app(AdvertisementService::class)->approve(Auth::user(), $this->advertisement);

        $this->refreshAdvertisement();
        session()->flash('advertisement_review_status', 'approved');
    }

    public function reject(): void
    {
        $this->validate(['rejectReason' => ['required', 'string', 'max:500']]);

        app(AdvertisementService::class)->reject(Auth::user(), $this->advertisement, $this->rejectReason);

        $this->rejectReason = '';
        $this->refreshAdvertisement();
        session()->flash('advertisement_review_status', 'rejected');
    }

    public function suspend(): void
    {
        Validator::make(
            ['suspendReason' => $this->suspendReason],
            ['suspendReason' => ['nullable', 'string', 'max:500']],
        )->validate();

        app(AdvertisementService::class)->suspend(Auth::user(), $this->advertisement, $this->suspendReason ?: null);

        $this->suspendReason = '';
        $this->refreshAdvertisement();
        session()->flash('advertisement_review_status', 'suspended');
    }

    public function restore(): void
    {
        app(AdvertisementService::class)->restore(Auth::user(), $this->advertisement);

        $this->refreshAdvertisement();
        session()->flash('advertisement_review_status', 'restored');
    }

    public function archive(): void
    {
        app(AdvertisementService::class)->archive(Auth::user(), $this->advertisement);

        $this->refreshAdvertisement();
        session()->flash('advertisement_review_status', 'archived');
    }

    public function retractTelegramPublications(): void
    {
        app(AdvertisementService::class)->retractTelegramPublicationsManually(Auth::user(), $this->advertisement);

        $this->refreshAdvertisement();
    }

    /**
     * Starts (or reuses) the document-review workflow for this exact
     * advertisement and immediately sends the admin's message. The two
     * calls are separate Service methods on purpose (see
     * TravelerVerificationDocumentService's docblock) — this action simply
     * chains them so the admin experiences a single "send" button
     * regardless of whether a TravelerVerification already existed.
     */
    public function sendDocumentRequest(): void
    {
        $this->validate(['adminMessage' => ['required', 'string', 'max:1000']]);

        $service = app(TravelerVerificationDocumentService::class);
        $verification = $service->ensureVerificationForAdvertisement(Auth::user(), $this->advertisement);
        $service->requestDocuments(Auth::user(), $verification, $this->adminMessage);

        $this->adminMessage = '';
        $this->loadVerification();
    }

    public function requestResubmission(): void
    {
        $this->validate([
            'resubmissionMessage' => ['required', 'string', 'max:1000'],
            'resubmissionTypes' => ['required', 'array', 'min:1'],
        ]);

        app(TravelerVerificationDocumentService::class)->requestResubmission(
            Auth::user(),
            $this->verification,
            $this->resubmissionMessage,
            $this->resubmissionTypes,
        );

        $this->resubmissionMessage = '';
        $this->resubmissionTypes = [];
        $this->loadVerification();
    }

    public function approveDocumentReview(): void
    {
        app(TravelerVerificationDocumentService::class)->approveDocumentReview(Auth::user(), $this->verification);

        $this->loadVerification();
    }

    public function rejectDocumentReviewAction(): void
    {
        $this->validate(['rejectDocumentReason' => ['required', 'string', 'max:500']]);

        app(TravelerVerificationDocumentService::class)->rejectDocumentReview(Auth::user(), $this->verification, $this->rejectDocumentReason);

        $this->rejectDocumentReason = '';
        $this->loadVerification();
    }

    /**
     * @return array<int, string>
     */
    public function documentTypes(): array
    {
        return TravelerVerificationDocument::TYPES;
    }

    private function loadVerification(): void
    {
        $this->verification = $this->advertisement->type === Advertisement::TYPE_TRAVELER
            ? TravelerVerification::query()
                ->where('advertisement_id', $this->advertisement->id)
                ->with('documents')
                ->latest('id')
                ->first()
            : null;
    }

    private function refreshAdvertisement(): void
    {
        $this->advertisement = $this->advertisement->fresh(['user', 'telegramPublications']);
        $this->loadVerification();
    }

    public function render()
    {
        return view('livewire.admin.advertisement-review')->layout('layouts.admin');
    }
}
