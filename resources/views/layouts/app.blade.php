<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' — '.config('app.name') : config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" type="image/png" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
    <meta name="theme-color" content="#C8102E">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="{{ __('common.brand_name') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="bg-surface-alt text-text font-sans min-h-screen">
    <a
        href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:bg-white focus:text-brand-red focus:rounded focus:px-4 focus:py-2 focus:shadow-lg"
    >
        {{ __('common.skip_to_content') }}
    </a>

    <x-site-nav />

    <main id="main-content" class="max-w-5xl mx-auto p-4">
        @isset($breadcrumbs)
            <x-breadcrumbs :items="$breadcrumbs" />
        @endisset

        {{ $slot }}
    </main>

    @livewireScripts
</body>
</html>
