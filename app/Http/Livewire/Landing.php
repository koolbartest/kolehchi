<?php

namespace App\Http\Livewire;

use Livewire\Component;

/**
 * Sprint 21A — public landing page (`/`). Previously included a
 * recent-listings preview reusing AdvertisementQueryService::publicQuery();
 * removed per explicit feedback ("the Hero's own مشاهده آگهی‌ها CTA already
 * routes to the same browse page, making this section redundant"). No
 * route, page, model, service, or business logic was removed —
 * AdvertisementQueryService and the /advertisements browse page remain
 * fully intact and unrelated to this change; only this Landing page's own
 * use of that service was dropped since nothing else on this page needed
 * it.
 */
class Landing extends Component
{
    public function render()
    {
        return view('livewire.landing')
            ->layout('layouts.app');
    }
}
