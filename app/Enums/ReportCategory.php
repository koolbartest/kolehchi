<?php

namespace App\Enums;

/**
 * Phase 15B-A — backed enum for the reporter-selected reason category.
 * Backed by `string` so it casts transparently to/from the plain `category`
 * string column on `reports` (see that migration's docblock for why the
 * column itself is a string, not a DB enum) via Eloquent's native enum
 * casting — App\Models\Report::casts() declares 'category' => self::class.
 *
 * `submit()` accepts this enum directly as a typed parameter (not a raw
 * string validated at runtime) — mirrors how
 * InteractionService::createFromAcceptedContactRequest() passes
 * InteractionStatus::Active directly; the PHP type system alone guarantees
 * validity, so no separate runtime validation of the category value is
 * needed anywhere in App\Services\ReportService.
 */
enum ReportCategory: string
{
    case Abuse = 'abuse';
    case Fraud = 'fraud';
    case Impersonation = 'impersonation';
    case Harassment = 'harassment';
    case UnsafeBehavior = 'unsafe_behavior';
    case PolicyViolation = 'policy_violation';
    case Other = 'other';
}
