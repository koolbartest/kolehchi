<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('common.nav_dashboard') }} — {{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#C8102E">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-gray-50 text-gray-900 font-sans min-h-screen">
    <header class="bg-brand-red text-white">
        <nav class="max-w-4xl mx-auto flex items-center justify-between p-4">
            <span class="font-bold">{{ __('common.brand_name') }}</span>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                <a href="{{ route('profile.edit') }}" wire:navigate>{{ __('common.nav_profile') }}</a>
                @if(auth()->user()->hasAnyRole(['owner','super_admin','admin','verification_admin','moderator']))
                    <a href="{{ route('admin.dashboard') }}">{{ __('common.nav_admin_panel') }}</a>
                @endif
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit">{{ __('common.logout') }}</button>
                </form>
            </div>
        </nav>
    </header>
    <main class="max-w-4xl mx-auto p-4">
        <h1 class="text-xl font-bold mb-4">{{ __('common.welcome', ['name' => auth()->user()->name]) }}</h1>
        <div class="bg-white border rounded p-4">
            <p class="text-sm text-gray-600">
                {{ __('common.account_status_label') }}: <strong>{{ __('common.status_'.auth()->user()->status) }}</strong> —
                {{ __('common.email_verified_label') }}: <strong>{{ auth()->user()->hasVerifiedEmail() ? __('common.yes') : __('common.no') }}</strong>
            </p>
            <p class="text-xs text-gray-400 mt-4">
                {{ __('common.dashboard_future_note') }}
            </p>
        </div>
    </main>
</body>
</html>
