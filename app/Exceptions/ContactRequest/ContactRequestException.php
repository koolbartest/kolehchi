<?php

namespace App\Exceptions\ContactRequest;

use RuntimeException;

/**
 * Thrown by App\Services\ContactRequestService::request() for every
 * business-rule (not authorization) rejection. Mirrors
 * App\Exceptions\Advertisement\AdvertisementEligibilityException's exact
 * pattern: $reason is a stable string, intended to be used as a
 * `contact_requests.*` translation key by whichever future caller (13B's
 * Livewire component, 13E's API controller) catches this — never rendered
 * to the user as-is.
 *
 * `advertisement_not_found` only ever fires for a genuine
 * check-then-act race (the row was deleted/hidden between the caller
 * resolving $advertisement — already through its own visibility-scoped
 * lookup, e.g. AdvertisementController::show()'s existing 404-for-hidden
 * pattern — and this method acquiring its lock a moment later), never as
 * a way to enumerate ids: the caller must already hold a concrete,
 * previously-visible Advertisement instance before this method is ever
 * called at all.
 *
 * Self-request ("cannot request contact for your own advertisement") is
 * deliberately NOT one of these reasons — that is an authorization
 * decision (ContactRequestPolicy::create()), not a business-rule state
 * check, and throws Illuminate\Auth\Access\AuthorizationException instead,
 * consistent with how every other Phase 2 Policy already draws this same
 * line.
 */
class ContactRequestException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
