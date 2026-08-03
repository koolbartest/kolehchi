<?php

namespace App\Http\Livewire\Admin;

use App\Enums\CommercialAdvertisementPlacement;
use App\Enums\CommercialAdvertisementType;
use App\Exceptions\CommercialAdvertisement\CommercialAdvertisementException;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;
use App\Models\CommercialAdvertisement;
use App\Services\CommercialAdvertisementService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Livewire\Component;

/**
 * Phase 18C — admin form to create a Commercial Advertisement (sponsor
 * placement). Mirrors App\Http\Livewire\Advertisements\Create's shape
 * (typed public property per field, rules() + $this->validate(), the sole
 * write path delegated to the Service), staff-only instead of any
 * authenticated user — Gate::authorize('create', ...) in mount() is the
 * early-403 counterpart to the identical check
 * CommercialAdvertisementService::create() independently repeats.
 *
 * `image_path` is deliberately a plain text input (a URL/path string), not
 * a real file-upload widget — a scope decision for this Phase, kept
 * narrow on purpose rather than introducing Livewire's WithFileUploads and
 * its own temporary-disk/validation surface into this slice. Uploading an
 * actual image file is left for a later, separately reviewed enhancement.
 *
 * `rotation_weight` is left blank by default (mirrors
 * CommercialAdvertisementService::create()'s own default-to-1 fallback
 * when omitted, rather than duplicating "1" as a hardcoded UI default that
 * could drift from the Service's own value).
 */
class CommercialAdvertisementCreate extends Component
{
    use BlocksDuringMaintenance;

    public string $type = '';

    public string $placement = '';

    public string $title = '';

    public string $body = '';

    public string $image_path = '';

    public string $link_url = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $rotation_weight = '';

    public function mount(): void
    {
        Gate::authorize('create', CommercialAdvertisement::class);
    }

    protected function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_column(CommercialAdvertisementType::cases(), 'value'))],
            'placement' => ['required', Rule::in(array_column(CommercialAdvertisementPlacement::cases(), 'value'))],
            'title' => ['required', 'string', 'max:255'],
            'body' => ['nullable', 'string'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'link_url' => ['required', 'url', 'max:255'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'rotation_weight' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function save(CommercialAdvertisementService $commercialAdvertisementService): void
    {
        $data = $this->validate();

        $data['body'] = $data['body'] !== '' ? $data['body'] : null;
        $data['image_path'] = $data['image_path'] !== '' ? $data['image_path'] : null;

        // Safe as null here (unlike CommercialAdvertisementEdit's identical
        // line): CommercialAdvertisementService::create() explicitly
        // applies `$validated['rotation_weight'] ?? 1`, so a null value is
        // exactly what makes that fallback engage.
        $data['rotation_weight'] = $data['rotation_weight'] !== '' ? $data['rotation_weight'] : null;

        try {
            $commercialAdvertisementService->create(Auth::user(), $data);
        } catch (CommercialAdvertisementException $e) {
            $this->addError('form', __('admin.commercial_advertisements_'.$e->reason));

            return;
        }

        session()->flash('commercial_advertisement_created', true);

        $this->redirect(route('admin.commercial-advertisements'), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.commercial-advertisement-create')->layout('layouts.admin');
    }
}
