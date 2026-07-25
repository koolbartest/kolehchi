<?php

namespace App\Http\Livewire\Advertisements;

use App\Enums\ContactRequestStatus;
use App\Exceptions\ContactRequest\ContactRequestException;
use App\Http\Concerns\RateLimitsSensitiveActions;
use App\Models\Advertisement;
use App\Models\ContactRequest;
use App\Services\ContactRequestService;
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
 */
class Show extends Component
{
    use RateLimitsSensitiveActions;

    public Advertisement $advertisement;

    public bool $hasPendingRequest = false;

    public bool $contactRequestSubmitted = false;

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

        if (! $requester->hasVerifiedEmail()) {
            $this->redirect(route('verification.notice'), navigate: true);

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

    public function render()
    {
        return view('livewire.advertisements.show')->layout('layouts.app');
    }
}
