<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('auth.verify_email_title') }} — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- همان لایهٔ پس‌زمینهٔ «White Overlay» مشترک layouts/guest.blade.php —
     این صفحه یک View معمولی Controller است (نه Livewire) و نمی‌تواند از
     ->layout('layouts.guest') استفاده کند، پس همان لایهٔ پس‌زمینهٔ مشترک
     عیناً اینجا تکرار شده؛ کارت سفید و متن داخل آن عمداً دست‌نخورده مانده. --}}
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
            <h1 class="text-xl font-bold mb-4 text-center">{{ __('auth.verify_email_title') }}</h1>

            <p class="text-sm text-gray-700 mb-4">
                {{ __('auth.verify_email_body') }}
            </p>

            @if (session('status') === 'verification-link-sent')
                <p class="text-green-700 text-sm mb-4">{{ __('auth.verification_link_sent') }}</p>
            @endif

            @if (session('onboarding_gate_message'))
                <p class="text-brand-red text-sm mb-4">{{ session('onboarding_gate_message') }}</p>
            @endif

            <form method="POST" action="{{ route('verification.send') }}">
                @csrf
                <button type="submit" class="w-full bg-brand-red text-white rounded p-2">{{ __('auth.resend_verification') }}</button>
            </form>

            <form method="POST" action="{{ route('logout') }}" class="mt-4">
                @csrf
                <button type="submit" class="w-full text-sm text-gray-600 underline">{{ __('auth.logout') }}</button>
            </form>
        </div>
    </main>
</body>
</html>
