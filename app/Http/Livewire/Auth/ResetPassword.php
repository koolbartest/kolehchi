<?php

namespace App\Http\Livewire\Auth;

use App\Http\Concerns\RateLimitsSensitiveActions;
use Illuminate\Auth\Events\PasswordReset as PasswordResetEvent;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Livewire\Component;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

class ResetPassword extends Component
{
    use RateLimitsSensitiveActions, BlocksDuringMaintenance;

    public string $token = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';

    public function mount(string $token, string $email = ''): void
    {
        $this->token = $token;
        $this->email = $email;
    }

    public function resetPassword(): void
    {
        $this->ensureActionIsNotRateLimited('reset-password', maxAttempts: 5, decaySeconds: 60);

        $this->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', \App\Support\PasswordPolicy::rules()],
        ]);

        $status = Password::reset(
            [
                'email' => $this->email,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
                'token' => $this->token,
            ],
            function ($user) {
                $user->forceFill([
                    'password' => Hash::make($this->password),
                    'remember_token' => Str::random(60),
                ])->save();

                // رفع اشکال Revision 4 مورد ۱۰ — رجوع به
                // App\Models\User::revokeAllTokensAndOtherSessions() برای تحلیل کامل.
                $user->revokeAllTokensAndOtherSessions();

                event(new PasswordResetEvent($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            $this->redirect(route('login', ['reset' => 'success']), navigate: true);

            return;
        }

        $this->addError('email', __('auth.invalid_reset_token'));
    }

    public function render()
    {
        return view('livewire.auth.reset-password')->layout('layouts.guest');
    }
}
