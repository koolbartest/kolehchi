<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <meta name="theme-color" content="#C8102E">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-gray-50 text-gray-900 font-sans min-h-screen">
    <header class="bg-brand-red text-white">
        <nav class="max-w-4xl mx-auto flex items-center justify-between p-4">
            <a href="{{ route('dashboard') }}" class="font-bold">{{ __('common.brand_name') }}</a>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                <a href="{{ route('dashboard') }}">{{ __('common.nav_dashboard') }}</a>
                <a href="{{ route('advertisements.index') }}">{{ __('common.nav_advertisements') }}</a>
                <a href="{{ route('traveler-verifications.index') }}">{{ __('common.nav_traveler_verifications_directory') }}</a>
                <a href="{{ route('profile.edit') }}">{{ __('common.nav_profile') }}</a>
                @auth
                    <a href="{{ route('advertisements.create') }}">{{ __('common.nav_create_advertisement') }}</a>
                    <a href="{{ route('advertisements.mine') }}">{{ __('common.nav_my_advertisements') }}</a>
                    <a href="{{ route('traveler-verifications.mine') }}">{{ __('common.nav_my_traveler_verifications') }}</a>
                    <a href="{{ route('contact-requests.received') }}">{{ __('common.nav_received_contact_requests') }}</a>
                    <a href="{{ route('contact-requests.sent') }}">{{ __('common.nav_sent_contact_requests') }}</a>
                    <a href="{{ route('interactions.mine') }}">{{ __('common.nav_my_interactions') }}</a>
                    @if(auth()->user()->hasAnyRole(['owner','super_admin','admin','verification_admin','moderator']))
                        <a href="{{ route('admin.dashboard') }}">{{ __('common.nav_admin_panel') }}</a>
                    @endif
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit">{{ __('common.logout') }}</button>
                    </form>
                @endauth
            </div>
        </nav>
    </header>
    <main class="max-w-4xl mx-auto p-4">
        {{ $slot }}
    </main>
    @livewireScripts
</body>
</html>
