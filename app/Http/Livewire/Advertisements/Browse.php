<?php

namespace App\Http\Livewire\Advertisements;

use App\Services\AdvertisementQueryService;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 2 Slice 5 — فهرست عمومی و قابل‌جست‌وجوی آگهی‌ها. تمام فیلتر/جست‌وجو
 * مستقیماً از AdvertisementQueryService::publicQuery() می‌آید (رجوع به
 * docblock آن کلاس، همان سرویسی که Api\AdvertisementController::index()
 * هم استفاده می‌کند) — هیچ منطق فیلتر/دیدپذیری اینجا تکرار نمی‌شود؛ این
 * Component فقط ورودی فرم را به آرایه Filter تبدیل می‌کند.
 *
 * فیلترهای کشور/شهر عمداً Input متنی آزادند (نه یک Dropdown با فهرست
 * کشور/شهر Hard-code شده) تا معماری چندکشوری از ابتدا حفظ شود — افزودن
 * کشور/شهر جدید (مثلاً استرالیا) هرگز نیازمند تغییر این Component نیست.
 */
class Browse extends Component
{
    use WithPagination;

    public string $type = '';

    public string $originCountry = '';

    public string $originCity = '';

    public string $destinationCountry = '';

    public string $destinationCity = '';

    public string $travelDateFrom = '';

    public string $travelDateTo = '';

    public string $keyword = '';

    public function updating(string $name): void
    {
        if ($name !== 'page') {
            $this->resetPage();
        }
    }

    public function render(AdvertisementQueryService $advertisements)
    {
        $filters = array_filter([
            'type' => $this->type,
            'origin_country' => $this->originCountry,
            'origin_city' => $this->originCity,
            'destination_country' => $this->destinationCountry,
            'destination_city' => $this->destinationCity,
            'travel_date_from' => $this->travelDateFrom,
            'travel_date_to' => $this->travelDateTo,
            'keyword' => $this->keyword,
        ]);

        $results = $advertisements->publicQuery($filters)
            ->with('user')
            ->paginate(12);

        return view('livewire.advertisements.browse', ['advertisements' => $results])
            ->layout('layouts.app');
    }
}
