<?php

namespace App\Http\Livewire\Profile;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Component;
use App\Http\Livewire\Concerns\BlocksDuringMaintenance;

class ChangePassword extends Component
{
    use BlocksDuringMaintenance;

    public string $current_password = '';
    public string $password = '';
    public string $password_confirmation = '';

    /**
     * رفع اشکال Revision 4 مورد ۱۰: بعد از تغییر موفق Password، همه
     * Sanctum Token های این کاربر و همه Session های وب *دیگر* او باطل
     * می‌شوند — رجوع به تحلیل کامل تصمیم در docblock
     * App\Models\User::revokeAllTokensAndOtherSessions(). خود همین
     * Session فعلی (که همین درخواست را اجرا کرده) دست‌نخورده می‌ماند —
     * کاربر بلافاصله بعد از تغییر Password از حساب خودش بیرون نمی‌رود.
     */
    public function update(): void
    {
        $this->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', \App\Support\PasswordPolicy::rules()],
        ]);

        $user = Auth::user();

        $user->forceFill([
            'password' => Hash::make($this->password),
        ])->save();

        $user->revokeAllTokensAndOtherSessions();

        $this->reset(['current_password', 'password', 'password_confirmation']);
        $this->dispatch('password-updated');
    }

    public function render()
    {
        return view('livewire.profile.change-password')->layout('layouts.app');
    }
}
