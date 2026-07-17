<?php

namespace App\Http\Concerns;

/**
 * استفاده در Livewire Components برای عملیات بسیار حساس (تغییر Role، Ban
 * دائم، تغییر تنظیمات حساس). چون Middleware مسیر فقط درخواست HTTP اولیه
 * صفحه را می‌پوشاند و نه هر Action داخلی Livewire (که از طریق همان صفحه
 * بارگذاری‌شده و با AJAX ارسال می‌شود)، این متد مستقیماً همان کلید Session
 * استاندارد Laravel را بررسی می‌کند که Middleware `password.confirm` هم
 * از آن استفاده می‌کند.
 *
 * الگوی استفاده در متد حساس یک Component:
 *
 *     if (! $this->ensurePasswordConfirmed()) {
 *         return;
 *     }
 */
trait RequiresPasswordConfirmation
{
    protected function ensurePasswordConfirmed(): bool
    {
        $confirmedAt = session('auth.password_confirmed_at');
        $timeout = config('auth.password_timeout', 10800);

        if (! $confirmedAt || (time() - (int) $confirmedAt) > $timeout) {
            $this->redirect(route('password.confirm', ['redirect' => url()->current()]), navigate: true);

            return false;
        }

        return true;
    }
}
