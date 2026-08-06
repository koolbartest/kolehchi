<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ config('app.name') }}</title>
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
<body class="bg-white text-gray-900 font-sans min-h-screen flex items-center justify-center p-4">
    <main class="w-full max-w-md">
        <div class="text-center mb-6">
            <span class="inline-block px-4 py-2 rounded bg-brand-red text-white font-bold">{{ __('common.brand_name') }}</span>
        </div>
        <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-6">
            {{ $slot }}
        </div>
    </main>
    @livewireScripts
</body>
</html>
