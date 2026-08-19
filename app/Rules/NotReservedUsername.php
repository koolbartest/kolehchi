<?php

namespace App\Rules;

use App\Models\ReservedUsername;
use App\Support\UsernameNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Blocks usernames matching the admin-managed reserved list in
 * App\Models\ReservedUsername, after canonicalizing the input the same way
 * the list itself is stored (App\Support\UsernameNormalizer) — so casing,
 * spacing, hyphen/underscore, zero-width characters, and Persian/Arabic
 * Yeh/Kaf variants cannot be used to bypass the check.
 */
class NotReservedUsername implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $normalized = UsernameNormalizer::normalize((string) $value);

        if ($normalized === '') {
            return;
        }

        if (ReservedUsername::where('normalized_value', $normalized)->exists()) {
            $fail(__('auth.username_reserved'));
        }
    }
}
