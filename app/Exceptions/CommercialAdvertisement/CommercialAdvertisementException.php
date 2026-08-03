<?php

namespace App\Exceptions\CommercialAdvertisement;

use RuntimeException;

/**
 * Thrown by App\Services\CommercialAdvertisementService for every
 * business-rule (not authorization) rejection. Mirrors
 * App\Exceptions\Report\ReportException's exact pattern: $reason is a
 * stable string, intended to be used as a translation key by whichever
 * future caller (Phase 18C's Livewire component) catches this — never
 * rendered to the user as-is.
 *
 * Reasons:
 *  - 'invalid_data': create()/update() input failed field validation
 *    (missing/invalid type, placement, title, link_url, starts_at/ends_at
 *    window, or rotation_weight).
 *  - 'not_found': update()/pause()/resume() targeted a row that no longer
 *    exists by the time the lock was acquired (e.g. concurrently
 *    soft-deleted).
 *  - 'not_active': pause() attempted on a Commercial Advertisement that is
 *    not currently `active` (already `paused` or `expired`).
 *  - 'not_paused': resume() attempted on a Commercial Advertisement that is
 *    not currently `paused` (already `active`, or `expired` — resume()
 *    never resurrects an expired placement, matching the Phase 18 plan's
 *    explicit "does not resurrect an Expired ad" decision).
 *
 * Unauthorized-actor rejection (not staff, or staff without
 * `manage-commercial-ads`) is deliberately NOT one of these reasons — that
 * is an authorization decision (CommercialAdvertisementPolicy), not a
 * business-rule state check, and throws
 * Illuminate\Auth\Access\AuthorizationException instead, consistent with
 * how every other Policy/Service pairing in this project draws this same
 * line.
 */
class CommercialAdvertisementException extends RuntimeException
{
    public function __construct(public readonly string $reason)
    {
        parent::__construct($reason);
    }
}
