@component('layouts.app')
    <div class="text-center py-8">
        <h1 class="text-h1 font-bold text-brand-red mb-2">{{ __('common.brand_name') }}</h1>
        <p class="text-body text-text-muted mb-6 max-w-xl mx-auto">
            {{ __('common.app_tagline') }}
        </p>

        {{-- Phase 18E — home banner sponsor placement slot; renders nothing when no ad is currently eligible --}}
        <div class="max-w-md mx-auto mb-6">
            <livewire:commercial-advertisements.placement-slot placement="home_banner" />
        </div>

        <div class="flex justify-center gap-3">
            <a href="{{ route('login') }}" class="bg-brand-red text-text-inverse px-4 py-2 rounded" wire:navigate>{{ __('common.login_button') }}</a>
            <a href="{{ route('register') }}" class="border border-brand-red text-brand-red px-4 py-2 rounded" wire:navigate>{{ __('common.register_button') }}</a>
        </div>

        <p class="text-caption text-text-muted mt-8 max-w-sm mx-auto">
            {{ __('common.phase1_scope_note') }}
        </p>
    </div>
@endcomponent
