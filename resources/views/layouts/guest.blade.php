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
{{-- همان لایهٔ پس‌زمینهٔ «White Overlay» مشترک layouts/app.blade.php —
     فقط پس‌زمینهٔ بیرونی صفحه تغییر کرده؛ کارت سفید ورود/ثبت‌نام و متن
     داخل آن (که خودشان bg-white/text-gray-900 صریح دارند) عمداً
     دست‌نخورده مانده‌اند — این مرحله فقط دربارهٔ پس‌زمینهٔ سراسری است، نه
     بازطراحی کامل فرم‌های Auth. --}}
<body class="bg-void text-text font-sans min-h-screen flex items-center justify-center p-4 relative isolate overflow-hidden">
    <div
        class="fixed inset-0 z-0"
        style="background-image: linear-gradient(rgba(240, 244, 248, 0.06), rgba(240, 244, 248, 0.10)), linear-gradient(135deg, rgba(18, 21, 31, 0.72), rgba(10, 12, 19, 0.60), rgba(10, 12, 19, 0.72)), url('{{ asset('images/landing/reference/hero-composite.jpg') }}'); background-size: cover; background-position: center; background-repeat: no-repeat;"
        aria-hidden="true"
    ></div>

    <main class="relative z-10 w-full max-w-md">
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
