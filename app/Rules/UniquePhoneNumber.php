<?php

namespace App\Rules;

use App\Models\User;
use App\Support\PhoneNormalizer;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * بررسی Unique بودن شماره تلفن بر اساس phone_hash (نه مقدار خام)، پس از
 * نرمال‌سازی یکسان با PhoneNormalizer. پیام خطا فارسی و واضح است
 * (رفع اشکال Revision 1: خطای خام Database Constraint به‌جای پیام کاربرپسند).
 */
class UniquePhoneNumber implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreUserId = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        $normalized = PhoneNormalizer::normalize((string) $value);

        if (! PhoneNormalizer::isValidFormat($normalized)) {
            $fail(__('profile.phone_invalid'));

            return;
        }

        $hash = PhoneNormalizer::hash($normalized);

        $exists = User::query()
            ->where('phone_hash', $hash)
            ->when($this->ignoreUserId, fn ($q) => $q->where('id', '!=', $this->ignoreUserId))
            ->exists();

        if ($exists) {
            $fail(__('profile.phone_duplicate'));
        }
    }
}
