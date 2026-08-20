<?php

namespace App\Http\Livewire\Auth;

use App\Http\Concerns\RateLimitsSensitiveActions;
use App\Models\User;
use App\Rules\AllowedEmailDomain;
use App\Rules\NotReservedUsername;
use App\Rules\UniqueUsernameCaseInsensitive;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Component;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * AUTH-001 — ثبت‌نام.
 * معیار پذیرش: ایمیل تکراری رد شود؛ Password Policy امن؛ Email Verification
 * ارسال شود؛ حساب قبل از تأیید ایمیل دسترسی محدود داشته باشد (MustVerifyEmail
 * روی مدل User فعال است، دسترسی محدود توسط middleware `verified` در routes اعمال می‌شود).
 *
 * Kolehchi registration redesign Slice 1: initial registration now collects
 * only username/email/password/password_confirmation. name/phone and Profile
 * creation move to the post-verification profile-completion step (a later
 * slice) — deliberately not built here.
 */
class Register extends Component
{
    use RateLimitsSensitiveActions, BlocksDuringMaintenance;

    public string $username = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * PRE-BETA Alpha smoke-test adjustment — username must be ASCII/Latin
     * only (English letters, digits, underscore); Persian/Arabic script,
     * spaces, hyphens, dots, zero-width characters, and every other
     * Unicode character are now rejected by the regex itself rather than
     * merely normalized away for comparison purposes (contrast with
     * App\Support\UsernameNormalizer, which still handles reserved-word/
     * uniqueness canonicalization for whatever ASCII value passes this
     * gate). Password minimum lowered to 8 for registration only — see
     * App\Support\PasswordPolicy's own docblock for why every other caller
     * of that shared policy is unaffected.
     */
    protected function rules(): array
    {
        return [
            'username' => [
                'required',
                'string',
                'min:3',
                'max:30',
                'regex:/^[a-zA-Z0-9_]+$/',
                new NotReservedUsername(),
                new UniqueUsernameCaseInsensitive(),
            ],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
                new AllowedEmailDomain(),
            ],
            'password' => ['required', 'confirmed', \App\Support\PasswordPolicy::rules(8)],
        ];
    }

    protected function messages(): array
    {
        return [
            'username.regex' => __('auth.username_format_invalid'),
        ];
    }

    public function register(): void
    {
        $this->ensureActionIsNotRateLimited('register', maxAttempts: 5, decaySeconds: 60);

        $validated = $this->validate();

        $user = DB::transaction(function () use ($validated) {
            /** @var User $user */
            $user = User::create([
                'username' => Str::lower($validated['username']),
                'email' => Str::lower($validated['email']),
                'password' => Hash::make($validated['password']),
            ]);

            $user->assignRole('user');

            return $user;
        });

        event(new Registered($user));

        Auth::login($user);

        $this->redirect(route('verification.notice'), navigate: true);
    }

    public function render()
    {
        return view('livewire.auth.register')->layout('layouts.guest');
    }
}
