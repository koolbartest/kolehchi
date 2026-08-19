<?php

namespace App\Http\Livewire\Advertisements;

use App\Enums\ContactRequestStatus;
use App\Enums\ReportCategory;
use App\Exceptions\ContactRequest\ContactRequestException;
use App\Exceptions\Report\ReportException;
use App\Exceptions\UserBlock\UserBlockException;
use App\Http\Concerns\RateLimitsSensitiveActions;
use App\Http\Livewire\Concerns\RedirectsToOnboarding;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Services\ContactRequestService;
use App\Services\ReportService;
use App\Services\UserBlockService;
use App\Support\MaintenanceMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Phase 2 Slice 5 — نمای جزئیات یک آگهی عمومی. دقیقاً همان قید
 * Advertisement::isPubliclyVisible() که Api\AdvertisementController::show()
 * استفاده می‌کند (رجوع به docblock آن) — بدون افشای این‌که آیا آگهی
 * غیرقابل‌مشاهده اصلاً وجود دارد یا فقط قابل‌مشاهده نیست، هر دو حالت با
 * همان ۴۰۴ پاسخ داده می‌شوند. اطلاعات مالک عمداً فقط به نام محدود است
 * (بدون تلفن/تلگرام) — افشای اطلاعات تماس یک Slice جداگانه و بعدی است.
 *
 * Phase 13B — added requestContact(), the only place
 * ContactRequestService::request() is ever called from the Website. This
 * Component decides nothing about eligibility, ownership, expiration, or
 * duplicate-request rules — every one of those checks lives exclusively
 * in ContactRequestService/ContactRequestPolicy (Phase 13A); this class
 * only maps the two exceptions that method can throw
 * (AuthorizationException, ContactRequestException) to a safe, localized
 * message, exactly like Livewire\Advertisements\Create::save() already
 * does for its own domain exception.
 *
 * Route `advertisements.show` has no auth middleware at all (guests must
 * be able to view listings), so authenticated/verified/active checks are
 * enforced *inside* requestContact() itself, never only by hiding the
 * button in the Blade view — "hiding a button is not sufficient
 * authorization" (binding project rule). The Blade view separately hides
 * the button for guests/unverified/self-owner purely for UX; a direct
 * Livewire call bypassing that still hits every one of the same checks
 * here.
 *
 * `$hasPendingRequest` is computed once in mount() — a plain existence
 * read for display purposes only, not a business-rule decision; the
 * Service's own re-check inside its transaction remains the sole
 * authority over whether a request can actually be created — so a
 * returning visitor immediately sees "request already pending" instead of
 * only discovering that after attempting to submit again.
 *
 * Uses App\Http\Concerns\RateLimitsSensitiveActions (the existing
 * project-wide mechanism for rate-limiting a Livewire action method
 * itself, not just a route — see that trait's own docblock) rather than
 * route `throttle:` middleware, since this route carries no middleware at
 * all for guests to still view it.
 *
 * Deliberately does NOT use BlocksDuringMaintenance (unlike Create/Edit):
 * that trait's bootXxx() runs on every request to the component,
 * including the plain read-only page load, which would block simply
 * *viewing* an advertisement during maintenance mode — guests and
 * everyone else must still be able to read listings then. Instead,
 * requestContact() calls App\Support\MaintenanceMode::
 * abortIfBlockingCurrentActor() directly, as its very first line — the
 * exact same check/staff-bypass logic BlocksDuringMaintenance itself now
 * delegates to (extracted in Phase 13B specifically so this action-level
 * caller does not need to reimplement it), aborting with the same 503 +
 * localized `common.maintenance_body` message, but only for this one
 * write action, never for mount()/render().
 *
 * Phase 15B-B1 — adds Report Advertisement, Report User (targeting the
 * advertisement owner — the "advertisement owner context" the approved
 * Report User scope calls for), and Block/Unblock of the owner. Every one
 * of these six new methods follows the exact same shape as
 * requestContact(): MaintenanceMode check first, an explicit Auth::user()
 * (redirecting a guest to login rather than silently no-op'ing), the
 * Service call, and a try/catch mapping AuthorizationException/the
 * relevant domain exception's $reason to a safe `reports.*`/`blocks.*`
 * translation key — this Component decides no business rule itself, exactly
 * like every other write action here. $isOwnerBlocked is read once in
 * mount() (display only, same non-authoritative-hint role as
 * $hasPendingRequest above) and kept in sync locally after a successful
 * block()/unblock() call; ReportService/UserBlockService remain the sole
 * authority over whether an action actually succeeds.
 */
class Show extends Component
{
    use RateLimitsSensitiveActions, RedirectsToOnboarding;

    public Advertisement $advertisement;

    public bool $hasPendingRequest = false;

    public bool $contactRequestSubmitted = false;

    public bool $showAdReportForm = false;

    public ?string $adReportCategory = null;

    public ?string $adReportExplanation = null;

    public bool $adReportSubmitted = false;

    public bool $showUserReportForm = false;

    public ?string $userReportCategory = null;

    public ?string $userReportExplanation = null;

    public bool $userReportSubmitted = false;

    public bool $isOwnerBlocked = false;

    public function mount(Advertisement $advertisement): void
    {
        if (! $advertisement->isPubliclyVisible()) {
            abort(404);
        }

        $this->advertisement = $advertisement->load('user');

        if (Auth::check()) {
            $this->hasPendingRequest = ContactRequest::query()
                ->where('advertisement_id', $this->advertisement->id)
                ->where('requester_id', Auth::id())
                ->where('status', ContactRequestStatus::Pending->value)
                ->exists();

            if ($this->advertisement->user && Auth::id() !== $this->advertisement->user_id) {
                $this->isOwnerBlocked = app(UserBlockService::class)->isBlocked(Auth::user(), $this->advertisement->user);
            }
        }
    }

    /**
     * The only place ContactRequestService::request() is ever called from
     * the Website. See the class docblock for the full authorization/
     * rate-limiting/duplicate-handling design.
     */
    public function requestContact(ContactRequestService $contactRequestService): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $requester = Auth::user();

        if (! $requester) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        // Kolehchi registration redesign Slice 5 — supersedes the old bare
        // hasVerifiedEmail() check with the full onboarding gate (email +
        // profile + Telegram link + Telegram OTP), redirecting to whichever
        // step is actually missing. Still a UX convenience only: the real,
        // unbypassable enforcement is ContactRequestPolicy::create() (via
        // User::isActiveForPlatform()) inside ContactRequestService::
        // request() below, which still runs and still throws regardless.
        if ($this->redirectToOnboardingIfIncomplete($requester)) {
            return;
        }

        if ($this->hasPendingRequest) {
            // Already known from mount()'s own read — no need to call the
            // Service (and therefore no need to acquire its lock) just to
            // be told the same thing again.
            return;
        }

        $this->ensureActionIsNotRateLimited('contact_request:'.$requester->id, 5, 60);

        try {
            $contactRequestService->request($requester, $this->advertisement);
        } catch (AuthorizationException) {
            $this->addError('contact_request', __('contact_requests.not_authorized'));

            return;
        } catch (ContactRequestException $e) {
            if ($e->reason === 'duplicate_pending_request') {
                $this->hasPendingRequest = true;

                return;
            }

            $this->addError('contact_request', __('contact_requests.'.$e->reason));

            return;
        }

        $this->hasPendingRequest = true;
        $this->contactRequestSubmitted = true;
    }

    public function toggleAdReportForm(): void
    {
        $this->showAdReportForm = ! $this->showAdReportForm;
    }

    public function submitAdvertisementReport(ReportService $reportService): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $reporter = Auth::user();

        if (! $reporter) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        $category = ReportCategory::tryFrom((string) $this->adReportCategory);

        if (! $category) {
            $this->addError('ad_report', __('reports.category_required'));

            return;
        }

        $this->ensureActionIsNotRateLimited('report:'.$reporter->id, 10, 60);

        try {
            $reportService->submit($reporter, $this->advertisement, $category, $this->adReportExplanation ?: null);
        } catch (AuthorizationException) {
            $this->addError('ad_report', __('reports.not_authorized'));

            return;
        } catch (ReportException $e) {
            $this->addError('ad_report', __('reports.'.$e->reason));

            return;
        }

        $this->showAdReportForm = false;
        $this->adReportCategory = null;
        $this->adReportExplanation = null;
        $this->adReportSubmitted = true;
    }

    public function toggleUserReportForm(): void
    {
        $this->showUserReportForm = ! $this->showUserReportForm;
    }

    public function submitUserReport(ReportService $reportService): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $reporter = Auth::user();

        if (! $reporter) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        if (! $this->advertisement->user) {
            $this->addError('user_report', __('reports.reportable_not_found'));

            return;
        }

        $category = ReportCategory::tryFrom((string) $this->userReportCategory);

        if (! $category) {
            $this->addError('user_report', __('reports.category_required'));

            return;
        }

        $this->ensureActionIsNotRateLimited('report:'.$reporter->id, 10, 60);

        try {
            $reportService->submit($reporter, $this->advertisement->user, $category, $this->userReportExplanation ?: null);
        } catch (AuthorizationException) {
            $this->addError('user_report', __('reports.not_authorized'));

            return;
        } catch (ReportException $e) {
            $this->addError('user_report', __('reports.'.$e->reason));

            return;
        }

        $this->showUserReportForm = false;
        $this->userReportCategory = null;
        $this->userReportExplanation = null;
        $this->userReportSubmitted = true;
    }

    public function blockOwner(UserBlockService $userBlockService): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $actor = Auth::user();

        if (! $actor) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        if (! $this->advertisement->user) {
            $this->addError('block', __('blocks.target_not_found'));

            return;
        }

        try {
            $userBlockService->block($actor, $this->advertisement->user);
        } catch (AuthorizationException) {
            $this->addError('block', __('blocks.not_authorized'));

            return;
        } catch (UserBlockException $e) {
            $this->addError('block', __('blocks.'.$e->reason));

            return;
        }

        $this->isOwnerBlocked = true;
        $this->hasPendingRequest = false;
        session()->flash('block_status', __('blocks.block_success'));
    }

    public function unblockOwner(UserBlockService $userBlockService): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        $actor = Auth::user();

        if (! $actor) {
            $this->redirect(route('login'), navigate: true);

            return;
        }

        if (! $this->advertisement->user) {
            $this->addError('block', __('blocks.target_not_found'));

            return;
        }

        try {
            $userBlockService->unblock($actor, $this->advertisement->user);
        } catch (AuthorizationException) {
            $this->addError('block', __('blocks.not_authorized'));

            return;
        } catch (UserBlockException $e) {
            $this->addError('block', __('blocks.'.$e->reason));

            return;
        }

        $this->isOwnerBlocked = false;
        session()->flash('block_status', __('blocks.unblock_success'));
    }

    public function render()
    {
        return view('livewire.advertisements.show')->layout('layouts.app');
    }
}
