<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Restricts registration to a config-driven email domain allowlist
 * (config('koolbar.registration.allowed_email_domains')). Server-side and
 * case-insensitive by design — never rely on frontend validation alone for
 * this check.
 */
class AllowedEmailDomain implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $email = (string) $value;
        $atPosition = strrpos($email, '@');

        if ($atPosition === false) {
            // Malformed address — the `email` format rule already reports this.
            return;
        }

        $domain = Str::lower(substr($email, $atPosition + 1));
        $allowedDomains = array_map('strtolower', config('koolbar.registration.allowed_email_domains', []));

        if (! in_array($domain, $allowedDomains, true)) {
            $fail(__('auth.email_domain_not_allowed'));
        }
    }
}
