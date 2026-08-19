<?php

namespace App\Http\Livewire\TravelerVerifications;

use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Http\Livewire\Concerns\RedirectsToOnboarding;
use App\Models\Advertisement;
use App\Services\AdvertisementQueryService;
use App\Services\TravelerVerificationService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Phase 2 Slice 10C-B — فرم وب ثبت درخواست احرازهویت مسافر. تک نقطه‌ای که
 * این Component به آن می‌سپارد TravelerVerificationService::register() است
 * (رجوع به docblock آن کلاس)؛ هیچ Status/مالکیت/قانون کسب‌وکاری اینجا
 * تصمیم‌گیری نمی‌شود — دقیقاً همان الگوی Advertisements\Create (Slice 7).
 *
 * عمداً هیچ Property عمومی برای user_id یا status وجود ندارد. عمداً هیچ
 * فیلد airline، آپلود مدرک، یا پرداخت وجود ندارد (خارج از محدوده این Slice
 * — رجوع به قیود صریح محصول). $data ورودی register() همیشه فقط از خروجی
 * $this->validate() می‌آید، که خودش زیرمجموعه‌ای از
 * TravelerVerification::MATERIAL_FIELDS است.
 *
 * advertisementId (اختیاری، Nullable): برخلاف API عمومی Slice 10B-1 (که
 * فقط وجود Advertisement را با guardAdvertisementReference() بررسی
 * می‌کند)، این فرم وب یک قید محصولی سخت‌گیرانه‌تر دارد — آگهی مرتبط باید
 * هم متعلق به همین کاربر باشد و هم از نوع «مسافر» باشد. این قید عمداً در
 * همین Component (به‌عنوان یک Validation Rule، نه در
 * TravelerVerificationService) اعمال می‌شود تا قرارداد/تست‌های موجود API و
 * Service (که چنین قیدی ندارند) دست‌نخورده بمانند؛ گزینه‌های Dropdown هم از
 * همان AdvertisementQueryService (نه Query مستقیم) می‌آیند تا هیچ منطق
 * فیلتر تکراری نوشته نشود.
 */
class Create extends Component
{
    use BlocksDuringMaintenance, RedirectsToOnboarding;

    public string $advertisementId = '';

    public string $originCountry = '';

    public string $originCity = '';

    public string $destinationCountry = '';

    public string $destinationCity = '';

    public string $flightDate = '';

    public string $contactPhone = '';

    public string $notes = '';

    public $eligibleAdvertisements;

    /**
     * Kolehchi registration redesign Slice 5 — the actual, unbypassable
     * gate is still TravelerVerificationPolicy::create() (via
     * User::isActiveForPlatform(), inside TravelerVerificationService::
     * register()); this mount()-time redirect is purely a UX improvement,
     * same as Advertisements\Create::mount().
     */
    public function mount(AdvertisementQueryService $advertisements): void
    {
        if ($this->redirectToOnboardingIfIncomplete(Auth::user())) {
            return;
        }

        $this->eligibleAdvertisements = $advertisements
            ->query(Auth::user(), ['user_id' => Auth::id(), 'type' => Advertisement::TYPE_TRAVELER])
            ->get(['id', 'title']);
    }

    protected function rules(): array
    {
        return [
            'advertisementId' => [
                'nullable',
                'integer',
                Rule::exists('advertisements', 'id')->where(function ($query) {
                    $query->where('user_id', Auth::id())->where('type', Advertisement::TYPE_TRAVELER);
                }),
            ],
            'originCountry' => ['nullable', 'string', 'max:2'],
            'originCity' => ['nullable', 'string', 'max:255'],
            'destinationCountry' => ['nullable', 'string', 'max:2'],
            'destinationCity' => ['nullable', 'string', 'max:255'],
            'flightDate' => ['required', 'date'],
            'contactPhone' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function save(TravelerVerificationService $travelerVerificationService): void
    {
        $validated = $this->validate();

        $data = [
            'advertisement_id' => $validated['advertisementId'] !== '' ? (int) $validated['advertisementId'] : null,
            'origin_country' => $validated['originCountry'],
            'origin_city' => $validated['originCity'],
            'destination_country' => $validated['destinationCountry'],
            'destination_city' => $validated['destinationCity'],
            'flight_date' => $validated['flightDate'],
            'contact_phone' => $validated['contactPhone'],
            'notes' => $validated['notes'],
        ];

        $travelerVerificationService->register(Auth::user(), $data);

        session()->flash('traveler_verification_created', true);

        $this->redirect(route('traveler-verifications.mine'), navigate: true);
    }

    public function render()
    {
        return view('livewire.traveler-verifications.create')->layout('layouts.app');
    }
}
