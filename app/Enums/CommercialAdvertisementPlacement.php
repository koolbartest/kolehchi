<?php

namespace App\Enums;

/**
 * Phase 18A — backed enum for where a Commercial Advertisement (sponsor
 * placement) is eligible to be displayed. Backed by `string` so it casts
 * transparently to/from the plain `placement` string column on
 * `commercial_advertisements` via Eloquent's native enum casting —
 * App\Models\CommercialAdvertisement::casts() declares
 * 'placement' => self::class.
 *
 * `CargoListing`/`TravelerListing`/`CompanionListing` intentionally use the
 * same three-way split as App\Models\Advertisement::TYPES (cargo/traveler/
 * companion) so a future rendering surface can resolve "which slot applies
 * to the listing currently being shown" with a direct value mapping — but
 * this enum stays independent of Advertisement's own type constants (no
 * shared source, no coupling between the two models). Which placements
 * actually resolve to a currently-eligible ad, and any rotation/selection
 * logic among multiple eligible ads for one placement, is deliberately not
 * implemented here — that is App\Services\CommercialAdvertisementQueryService's
 * responsibility (Phase 18B), not this domain-foundation enum's.
 */
enum CommercialAdvertisementPlacement: string
{
    case HomeBanner = 'home_banner';
    case SearchBanner = 'search_banner';
    case CargoListing = 'cargo_listing';
    case TravelerListing = 'traveler_listing';
    case CompanionListing = 'companion_listing';
}
