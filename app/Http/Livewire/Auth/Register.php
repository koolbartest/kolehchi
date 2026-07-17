<?php

namespace App\Http\Livewire\Auth;

use App\Http\Concerns\RateLimitsSensitiveActions;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Component;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * AUTH-001 — ثبت‌نام.
 * معیار پذیرش: ایمیل تکراری رد شود؛ Password Policy امن؛ Email Verification
 * ارسال شود؛ حساب قبل از تأیید ایمیل دسترسی محدود داشته باشد (MustVerifyEmail
 * روی مدل User فعال است، دسترسی محدود توسط middleware `verified` در routes اعمال می‌شود).
 */
class Register extends Component
{
    use RateLimitsSensitiveActions, BlocksDuringMaintenance;

    public string $name = '';
    public string $email = '';
    public string $phone = '';
    public string $password = '';
    public string $password_confirmation = '';

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')],
            'phone' => ['required', 'string', 'max:32', new \App\Rules\UniquePhoneNumber()],
            'password' => ['required', 'confirmed', \App\Support\PasswordPolicy::rules()],
        ];
    }

    public function register(): void
    {
        $this->ensureActionIsNotRateLimited('register', maxAttempts: 5, decaySeconds: 60);

        $validated = $this->validate();

        $user = DB::transaction(function () use ($validated) {
            /** @var User $user */
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
            ]);

            $user->phone = $validated['phone'];
            $user->save();

            $user->assignRole('user');

            Profile::create([
                'user_id' => $user->id,
                'display_name' => $validated['name'],
            ]);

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
