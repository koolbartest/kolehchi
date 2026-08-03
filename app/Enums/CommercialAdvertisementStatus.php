<?php

namespace App\Enums;

/**
 * Phase 18A — backed enum for Commercial Advertisement (sponsor placement)
 * lifecycle status. Backed by `string` so it casts transparently to/from the
 * plain `status` string column on `commercial_advertisements` via
 * Eloquent's native enum casting — App\Models\CommercialAdvertisement::
 * casts() declares 'status' => self::class.
 *
 * Exactly three states, matching the source requirement text ("active/
 * paused/expired") literally — deliberately not modeled after
 * App\Models\Advertisement's larger STATUSES set (which also has
 * pending_review/rejected/suspended/archived): a Commercial Advertisement
 * has no staff-approval workflow of its own (it is staff-authored directly,
 * never submitted by a public user — see Phase 18 plan §2/§3) and no
 * `archived` state is introduced. No transition method exists on the model
 * yet — App\Services\CommercialAdvertisementService (Phase 18B) is where
 * `Active`→`Paused`→`Active` and `Active`→`Expired` transitions will be
 * implemented and guarded.
 */
enum CommercialAdvertisementStatus: string
{
    case Active = 'active';
    case Paused = 'paused';
    case Expired = 'expired';
}
