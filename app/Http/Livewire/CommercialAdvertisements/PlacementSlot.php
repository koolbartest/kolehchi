<?php

namespace App\Http\Livewire\CommercialAdvertisements;

use App\Enums\CommercialAdvertisementPlacement;
use App\Services\CommercialAdvertisementQueryService;
use Livewire\Component;

/**
 * Phase 18E — the single public rendering surface for the Commercial
 * Advertisement (sponsor placement) domain. Deliberately the *only* caller
 * of App\Services\CommercialAdvertisementQueryService::eligibleForPlacement()
 * anywhere in this project (see that method's own docblock, and
 * App\Models\CommercialAdvertisement's docblock for why "eligible to
 * display" was kept out of the model entirely and centralized there
 * instead) — every public page that wants to show a sponsor placement
 * embeds this Component rather than querying eligibility itself, so there
 * is exactly one implementation of "which ad, if any, is currently
 * eligible for this slot," never a second, potentially-diverging one per
 * page.
 *
 * Intentionally stateless and unauthenticated-safe: `eligibleForPlacement()`
 * requires no actor and performs no authorization check (unlike
 * `adminQuery()`), matching `AdvertisementQueryService::publicQuery()`'s
 * identical "public read, no Gate" precedent. No `mount()` override, no
 * public property beyond `$placement`, no wire:click action — this
 * Component only ever renders.
 *
 * `$placement` is accepted as a plain string (the literal enum value,
 * e.g. `'home_banner'`) rather than a typed `CommercialAdvertisementPlacement`
 * property, because Livewire component properties passed via the
 * `<livewire:.../>` Blade tag must be scalar/array (or otherwise
 * serializable) — the enum conversion happens once, inside render(), not
 * as the property's own type.
 */
class PlacementSlot extends Component
{
    public string $placement;

    public function render(CommercialAdvertisementQueryService $commercialAdvertisements)
    {
        $commercialAdvertisement = $commercialAdvertisements->eligibleForPlacement(
            CommercialAdvertisementPlacement::from($this->placement),
        );

        return view('livewire.commercial-advertisements.placement-slot', [
            'commercialAdvertisement' => $commercialAdvertisement,
        ]);
    }
}
