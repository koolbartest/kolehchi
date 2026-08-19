<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Nnjeim\World\Models\City as WorldCity;

/**
 * Validates that a city name belongs to the given country, using the same
 * World dataset lookup already used by App\Http\Livewire\Advertisements\Create
 * and Browse. Extracted into a reusable rule (see App\Rules\ValidCountry).
 */
class CityBelongsToCountry implements ValidationRule
{
    public function __construct(private readonly ?string $countryCode)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if ($this->countryCode === null || $this->countryCode === '') {
            $fail(__('profile.city_invalid'));

            return;
        }

        $belongsToCountry = WorldCity::query()
            ->where('country_code', $this->countryCode)
            ->where('name', $value)
            ->exists();

        if (! $belongsToCountry) {
            $fail(__('profile.city_invalid'));
        }
    }
}
