<?php

namespace App\Enums;

/**
 * Phase 13A — the first native PHP backed enum in this project, approved
 * specifically for the Contact Request domain (owner decision; every prior
 * Phase 2 status — Advertisement, TravelerVerification, User — is instead a
 * plain string class-constant with a matching `STATUSES`/`TYPES` array).
 * This is a deliberate one-time deviation for this new domain, not a silent
 * retrofit of older domains, and not itself a project-wide convention
 * change.
 *
 * Backed by `string` so it casts transparently to/from the plain `status`
 * string column on `contact_requests` (see that migration's docblock for
 * why the column itself is a string, not a DB enum) via Eloquent's native
 * enum casting — `App\Models\ContactRequest::casts()` declares
 * `'status' => self::class` and Laravel handles the ->value conversion on
 * save/read automatically, with no manual mapping code anywhere.
 */
enum ContactRequestStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Declined = 'declined';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
}
