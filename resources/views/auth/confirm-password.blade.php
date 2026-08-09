<!DOCTYPE html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('auth.confirm_password_title') }} — {{ config('app.name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white text-gray-900 font-sans min-h-screen flex items-center justify-center p-4">
    <main class="w-full max-w-md">
        <div class="text-center mb-6">
            <span class="inline-block px-4 py-2 rounded bg-brand-red text-white font-bold">{{ __('common.brand_name') }}</span>
        </div>
        <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-6">
            <h1 class="text-xl font-bold mb-4 text-center">{{ __('auth.confirm_password_title') }}</h1>
            <p class="text-sm text-gray-600 mb-4">{{ __('auth.confirm_password_body') }}</p>

            <form
                method="POST"
                action="{{ route('password.confirm.store', request()->query()) }}"
                class="space-y-4"
                onsubmit="this.querySelector('button[type=submit]').setAttribute('disabled','disabled'); this.querySelector('button[type=submit]').textContent = '{{ __('auth.confirm_loading') }}';"
            >
                @csrf
                @error('rate_limit') <p role="alert" class="text-brand-red text-sm">{{ $message }}</p> @enderror
                <div>
                    <label for="confirm-password-input" class="block text-sm mb-1">{{ __('auth.password') }}</label>
                    <input id="confirm-password-input" type="password" name="password" class="w-full border rounded p-2" autofocus autocomplete="current-password">
                    @error('password') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
                </div>
                <button type="submit" class="w-full bg-brand-red text-white rounded p-2 disabled:opacity-50 disabled:cursor-not-allowed">{{ __('auth.confirm') }}</button>
            </form>
        </div>
    </main>
</body>
</html>
