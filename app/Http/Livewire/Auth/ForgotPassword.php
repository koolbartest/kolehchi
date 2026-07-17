<?php

namespace App\Http\Livewire\Auth;

use App\Http\Concerns\RateLimitsSensitiveActions;
use Illuminate\Support\Facades\Password;
use Livewire\Component;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

/**
 * AUTH-003 — بازیابی Password.
 * عدم افشای وجود یا عدم وجود ایمیل: پیام موفقیت همیشه یکسان نمایش داده می‌شود،
 * صرف‌نظر از این‌که ایمیل در سیستم موجود باشد یا نه.
 */
class ForgotPassword extends Component
{
    use RateLimitsSensitiveActions, BlocksDuringMaintenance;

    public string $email = '';
    public bool $submitted = false;

    public function sendResetLink(): void
    {
        $this->ensureActionIsNotRateLimited('forgot-password', maxAttempts: 5, decaySeconds: 60);

        $this->validate(['email' => ['required', 'email']]);

        Password::sendResetLink(['email' => $this->email]);

        // پیام یکسان در هر دو حالت موفق/ناموفق — طبق AUTH-003.
        $this->submitted = true;
    }

    public function render()
    {
        return view('livewire.auth.forgot-password')->layout('layouts.guest');
    }
}
