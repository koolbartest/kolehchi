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
 * Phase 18C — admin form to edit an existing Commercial Advertisement
 * (sponsor placement). Mirrors App\Http\Livewire\Advertisements\Edit's
 * shape: $commercialAdvertisement is resolved via route model binding
 * (never from client input), Gate::authorize('update', ...) in mount() is
 * the early-403 counterpart to the identical check
 * CommercialAdvertisementService::update() independently repeats, and this
 * class decides no business rule of its own.
 *
 * This is a full-replacement edit — every field is resubmitted on save(),
 * matching CommercialAdvertisementService::update()'s own documented
 * full-replacement contract (see that method's docblock). `status` is
 * deliberately not editable here at all — no property, no rule, no field
 * in this form — pause()/resume() (Phase 18D) are the only paths that may
 * ever change it.
 *
 * See CommercialAdvertisementCreate's docblock for why `image_path` is a
 * plain text input rather than a real file-upload widget in this Phase.
 */
class CommercialAdvertisementEdit extends Component
{
    use BlocksDuringMaintenance;

    public CommercialAdvertisement $commercialAdvertisement;

    public string $type = '';

    public string $placement = '';

    public string $title = '';

    public string $body = '';

    public string $image_path = '';

    public string $link_url = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $rotation_weight = '';

    public function mount(CommercialAdvertisement $commercialAdvertisement): void
    {
        Gate::authorize('update', $commercialAdvertisement);

        $this->commercialAdvertisement = $commercialAdvertisement;
        $this->type = $commercialAdvertisement->type->value;
        $this->placement = $commercialAdvertisement->placement->value;
        $this->title = $commercialAdvertisement->title;
        $this->body = (string) $commercialAdvertisement->body;
        $this->image_path = (string) $commercialAdvertisement->image_path;
        $this->link_url = $commercialAdvertisement->link_url;
        // 'Y-m-d\TH:i' (not toDateTimeString()'s 'Y-m-d H:i:s') to match
        // exactly what an HTML <input type="datetime-local"> expects/
        // produces — a mismatched pre-filled format would render as an
        // empty/invalid field in a real browser even though the underlying
        // value is perfectly valid for submission.
        $this->starts_at = $commercialAdvertisement->starts_at->format('Y-m-d\TH:i');
        $this->ends_at = $commercialAdvertisement->ends_at->format('Y-m-d\TH:i');
        $this->rotation_weight = (string) $commercialAdvertisement->rotation_weight;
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
        // Deliberately defaults to '1', never null: unlike create(),
        // CommercialAdvertisementService::update() has no "null means
        // default to 1" fallback of its own (it performs a plain
        // full-replacement fill()) — sending null here would attempt to
        // write NULL into the `rotation_weight` column, which is NOT NULL
        // with no DB-level default applied on an UPDATE. This form always
        // pre-fills the field with the row's current value in mount(), so
        // this fallback only ever engages if a staff member explicitly
        // clears it.
        $data['rotation_weight'] = $data['rotation_weight'] !== '' ? $data['rotation_weight'] : '1';

        try {
            $commercialAdvertisementService->update(Auth::user(), $this->commercialAdvertisement, $data);
        } catch (CommercialAdvertisementException $e) {
            $this->addError('form', __('admin.commercial_advertisements_'.$e->reason));

            return;
        }

        session()->flash('commercial_advertisement_updated', true);

        $this->redirect(route('admin.commercial-advertisements'), navigate: true);
    }

    public function render()
    {
        return view('livewire.admin.commercial-advertisement-edit')->layout('layouts.admin');
    }
}
