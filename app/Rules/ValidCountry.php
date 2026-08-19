<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Nnjeim\World\Models\Country as WorldCountry;

/**
 * Validates an ISO2 country code against the local World dataset (same
 * source of truth already used by App\Http\Livewire\Advertisements\Create
 * and Browse for origin/destination country validation — extracted here
 * into a reusable rule since Profile Completion is a third call site).
 */
class ValidCountry implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! WorldCountry::query()->where('iso2', $value)->exists()) {
            $fail(__('profile.country_invalid'));
        }
    }
}
