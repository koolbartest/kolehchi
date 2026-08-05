@component('layouts.app', ['title' => __('landing.privacy_title')])
    <h1 class="text-h2 font-bold mb-4">{{ __('landing.privacy_title') }}</h1>

    <x-card>
        <p class="text-body text-text-muted">{{ __('landing.privacy_placeholder_body') }}</p>
    </x-card>

    <a href="{{ route('home') }}" class="inline-block mt-4 text-brand-red font-semibold hover:underline" wire:navigate>
        {{ __('landing.back_to_home') }}
    </a>
@endcomponent
