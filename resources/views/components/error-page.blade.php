@props([
    'code' => null,
    'title',
    'message',
])

<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} — {{ config('app.name') }}</title>
    <link rel="manifest" href="{{ asset('manifest.json') }}">
    <link rel="icon" type="image/png" href="{{ asset('icons/icon-192.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('icons/icon-192.png') }}">
    <meta name="theme-color" content="#C8102E">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-surface-alt text-text font-sans min-h-screen flex items-center justify-center p-4">
    <a
        href="#error-main"
        class="sr-only focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50 focus:bg-white focus:text-brand-red focus:rounded focus:px-4 focus:py-2 focus:shadow-lg"
    >
        {{ __('common.skip_to_content') }}
    </a>

    <main id="error-main" class="w-full max-w-md text-center">
        <div class="mb-6">
            <span class="inline-block px-4 py-2 rounded bg-brand-red text-white font-bold">{{ __('common.brand_name') }}</span>
        </div>

        <div class="bg-surface border border-border rounded-lg shadow-sm p-6 sm:p-8">
            @if($code)
                <p class="text-caption font-semibold text-text-muted tracking-wide uppercase mb-2">
                    {{ __('errors.error_code_label', ['code' => $code]) }}
                </p>
            @endif

            <h1 class="text-h2 font-bold mb-3">{{ $title }}</h1>
            <p class="text-body text-text-muted mb-6">{{ $message }}</p>

            <div class="flex flex-wrap justify-center gap-3">
                <a
                    href="{{ route('home') }}"
                    class="inline-flex items-center justify-center min-h-11 bg-brand-red text-white rounded px-4 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-red"
                >
                    {{ __('errors.back_home') }}
                </a>
                @auth
                    <a
                        href="{{ route('dashboard') }}"
                        class="inline-flex items-center justify-center min-h-11 border border-brand-red text-brand-red rounded px-4 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-red"
                    >
                        {{ __('errors.back_dashboard') }}
                    </a>
                @endauth
            </div>
        </div>
    </main>
</body>
</html>
