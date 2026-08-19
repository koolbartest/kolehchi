<?php

namespace App\Rules;

use App\Models\User;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Str;

/**
 * Case-insensitive username uniqueness, independent of the database's
 * collation (SQLite's default collation is case-sensitive, so a plain
 * Rule::unique() is not reliable here across the drivers this project runs
 * on — see the Slice 1 audit).
 */
class UniqueUsernameCaseInsensitive implements ValidationRule
{
    public function __construct(private readonly ?int $ignoreUserId = null)
    {
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $exists = User::whereRaw('LOWER(username) = ?', [Str::lower((string) $value)])
            ->when($this->ignoreUserId, fn ($query) => $query->where('id', '!=', $this->ignoreUserId))
            ->exists();

        if ($exists) {
            $fail(__('auth.username_taken'));
        }
    }
}
