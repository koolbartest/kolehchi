<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#C8102E">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white text-gray-900 font-sans min-h-screen flex flex-col items-center justify-center p-6 text-center">
    <h1 class="text-2xl font-bold text-brand-red mb-2">{{ __('common.brand_name') }}</h1>
    <p class="text-gray-600 mb-6">
        {{ __('common.app_tagline') }}
    </p>

    {{-- Phase 18E — home banner sponsor placement slot; renders nothing when no ad is currently eligible --}}
    <div class="w-full max-w-md mb-6">
        <livewire:commercial-advertisements.placement-slot placement="home_banner" />
    </div>

    <div class="flex gap-3">
        <a href="{{ route('login') }}" class="bg-brand-red text-white px-4 py-2 rounded" wire:navigate>{{ __('common.login_button') }}</a>
        <a href="{{ route('register') }}" class="border border-brand-red text-brand-red px-4 py-2 rounded" wire:navigate>{{ __('common.register_button') }}</a>
    </div>
    <p class="text-xs text-gray-400 mt-8 max-w-sm">
        {{ __('common.phase1_scope_note') }}
    </p>
</body>
</html>
