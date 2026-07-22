<?php

namespace App\Http\Livewire\TravelerVerifications;

use App\Services\TravelerVerificationQueryService;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 2 Slice 10D — عمومی و قابل‌مشاهده برای مهمان (Guest): فهرست
 * «مسافران احرازهویت‌شده» فعال. تمام فیلتر/دیدپذیری مستقیماً از
 * TravelerVerificationQueryService::publicQuery() می‌آید (رجوع به docblock
 * آن متد) — این Component هیچ Query مستقیمی نمی‌سازد و هیچ منطق
 * دیدپذیری/فیلتر خودش ندارد، دقیقاً همان الگوی Advertisements\Browse
 * (Slice 5). به همین دلیل هیچ Gate::authorize ای هم اینجا لازم نیست:
 * publicQuery() خودش تنها رکوردهای approved/غیرمنقضی را برمی‌گرداند،
 * TravelerVerificationPolicy اصلاً مصرف نمی‌شود (رجوع به docblock
 * publicQuery()).
 *
 * فیلترهای کشور/شهر عمداً Input متنی آزادند (نه Dropdown با فهرست
 * Hard-code شده) — همان دلیل مستندشده در Browse.
 *
 * View مصرف‌کننده این Component (`directory.blade.php`) مسئول است که هیچ
 * فیلد محرمانه/داخلی (contact_phone، notes، rejection_reason، reviewed_by،
 * reviewed_at) را Render نکند، و آگهی مرتبط را فقط وقتی نشان دهد که
 * `$verification->advertisement?->isPubliclyVisible()` باشد.
 */
class Directory extends Component
{
    use WithPagination;

    public string $originCountry = '';

    public string $originCity = '';

    public string $destinationCountry = '';

    public string $destinationCity = '';

    public string $flightDateFrom = '';

    public string $flightDateTo = '';

    public function updating(string $name): void
    {
        if ($name !== 'page') {
            $this->resetPage();
        }
    }

    public function render(TravelerVerificationQueryService $travelerVerifications)
    {
        $filters = array_filter([
            'origin_country' => $this->originCountry,
            'origin_city' => $this->originCity,
            'destination_country' => $this->destinationCountry,
            'destination_city' => $this->destinationCity,
            'flight_date_from' => $this->flightDateFrom,
            'flight_date_to' => $this->flightDateTo,
        ]);

        $results = $travelerVerifications->publicQuery($filters)
            ->with(['user', 'advertisement'])
            ->paginate(12);

        return view('livewire.traveler-verifications.directory', ['verifications' => $results])
            ->layout('layouts.app');
    }
}
