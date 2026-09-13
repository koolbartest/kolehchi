<?php

namespace App\Policies;

use App\Models\TravelerVerification;
use App\Models\User;

/**
 * Phase 2 Slice 10A — minimal policy for the Registered Traveler backend
 * foundation. Unlike AdvertisementPolicy, there is no public/guest path: a
 * traveler verification record (which can carry a private contact phone)
 * is only ever visible to its owner or to staff.
 *
 * canModerate() intentionally does NOT grant `admin` a default pass, unlike
 * AdvertisementPolicy::canModerate() (which grants admin by role alone).
 * This mirrors the permission RoleSeeder already seeds specifically for
 * this domain — `approve-traveler-verifications`, pre-existing before this
 * slice — which was clearly intended to gate this ability independently of
 * role. owner/super_admin still get access, both via the explicit
 * hasAnyRole() check below and via the global Gate::before bypass in
 * AppServiceProvider.
 */
class TravelerVerificationPolicy
{
    public function viewAny(?User $actor): bool
    {
        return $actor !== null;
    }

    public function view(User $actor, TravelerVerification $verification): bool
    {
        return $actor->id === $verification->user_id || $this->canModerate($actor);
    }

    public function create(User $actor): bool
    {
        return $actor->canManageListings();
    }

    /**
     * Owner may cancel their own registration while it is still active;
     * staff may cancel any.
     */
    public function cancel(User $actor, TravelerVerification $verification): bool
    {
        if ($actor->id === $verification->user_id) {
            return $actor->isActive();
        }

        return $this->canModerate($actor);
    }

    public function approve(User $actor, TravelerVerification $verification): bool
    {
        return $this->canModerate($actor);
    }

    public function reject(User $actor, TravelerVerification $verification): bool
    {
        return $this->canModerate($actor);
    }

    public function expire(User $actor, TravelerVerification $verification): bool
    {
        return $this->canModerate($actor);
    }

    /**
     * Consumed by TravelerVerificationQueryService — same role as
     * AdvertisementPolicy::viewAnyStatus().
     */
    public function viewAnyStatus(User $actor): bool
    {
        return $this->canModerate($actor);
    }

    /**
     * Kolehchi traveler-review — owner-only upload ability. Deliberately
     * NOT canModerate()'s "or staff" branch, unlike cancel(): staff review
     * documents (viewDocument()/manageDocumentReview() below) but never
     * upload on the owner's behalf — that would defeat the point of the
     * owner attesting to their own identity documents.
     */
    public function uploadDocument(User $actor, TravelerVerification $verification): bool
    {
        return $actor->id === $verification->user_id && $actor->isActive();
    }

    /**
     * View/download a single document. Exactly the same rule as view()
     * above (owner or moderator) — kept as its own named ability rather
     * than reusing view() directly so App\Http\Controllers\
     * TravelerVerificationDocumentController's intent reads clearly at the
     * call site, and so this can diverge from view() later without
     * silently changing document access too.
     */
    public function viewDocument(User $actor, TravelerVerification $verification): bool
    {
        return $actor->id === $verification->user_id || $this->canModerate($actor);
    }

    /**
     * Admin-side document-review actions: send a message/request, request
     * resubmission of specific documents, approve or reject the document
     * review. Same bar as approve()/reject()/expire() above.
     */
    public function manageDocumentReview(User $actor, TravelerVerification $verification): bool
    {
        return $this->canModerate($actor);
    }

    protected function canModerate(User $actor): bool
    {
        if (! $actor->isActive()) {
            return false;
        }

        return $actor->hasAnyRole(['owner', 'super_admin'])
            || $actor->can('approve-traveler-verifications');
    }
}
