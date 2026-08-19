<?php

namespace App\Http\Livewire\Profile;

use App\Rules\CityBelongsToCountry;
use App\Rules\UniquePhoneNumber;
use App\Rules\ValidCountry;
use App\Services\ProfileService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * Kolehchi registration redesign Slice 3 — the post-verification
 * profile-completion step. Reachable only by a verified user (route
 * middleware: auth+verified, see routes/web.php). Deliberately separate
 * from App\Http\Livewire\Profile\EditProfile: phone is #[Locked] there
 * (identity field, never editable after this one-time completion), but is
 * the whole point of this component — it is written exactly once here via
 * App\Services\ProfileService::completeProfile(), never again through any
 * other form.
 */
class CompleteProfile extends Component
{
    use BlocksDuringMaintenance;

    public string $name = '';

    public string $phone = '';

    public string $country_code = '';

    public string $city = '';

    public string $address = '';

    /**
     * Already-complete users have nothing to do here — redirect them to the
     * dashboard rather than showing a form that would just re-submit the
     * same data. Covers the "existing user with phone+country recognized
     * as complete" backward-compatibility requirement.
     */
    public function mount(): void
    {
        if (Auth::user()->hasCompletedProfile()) {
            $this->redirect(route('dashboard'), navigate: true);
        }
    }

    protected function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32', new UniquePhoneNumber(Auth::id())],
            'country_code' => ['required', 'string', 'size:2', new ValidCountry()],
            'city' => ['nullable', 'string', 'max:255', new CityBelongsToCountry($this->country_code ?: null)],
            'address' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * Normalizes country/city before validation runs (not just on the way
     * out) so ValidCountry/CityBelongsToCountry compare against exactly
     * what's stored: World's `countries.iso2` / `cities.country_code` are
     * always uppercase ISO2 with no case-insensitive collation configured
     * on this SQLite connection, so an untrimmed or lowercase "ca" would
     * silently fail country lookup and, worse, fail city-belongs-to-country
     * lookup even for a correct city. City is intentionally trimmed only,
     * never cased — city names are mixed-case ("Vancouver") unlike ISO2.
     */
    public function save(): void
    {
        $this->country_code = strtoupper(trim($this->country_code));
        $this->city = trim($this->city);

        $validated = $this->validate();

        app(ProfileService::class)->completeProfile(Auth::user(), $validated);

        $this->redirect(route('dashboard'), navigate: true);
    }

    public function render()
    {
        return view('livewire.profile.complete-profile')->layout('layouts.app');
    }
}
