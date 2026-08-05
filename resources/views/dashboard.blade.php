@component('layouts.app', ['title' => __('common.nav_dashboard')])
    <h1 class="text-h2 font-bold mb-4">{{ __('common.welcome', ['name' => auth()->user()->name]) }}</h1>

    <x-card>
        <p class="text-small text-text-muted">
            {{ __('common.account_status_label') }}: <strong class="text-text">{{ __('common.status_'.auth()->user()->status) }}</strong> —
            {{ __('common.email_verified_label') }}: <strong class="text-text">{{ auth()->user()->hasVerifiedEmail() ? __('common.yes') : __('common.no') }}</strong>
        </p>
        <p class="text-caption text-text-muted mt-4">
            {{ __('common.dashboard_future_note') }}
        </p>
    </x-card>
@endcomponent
