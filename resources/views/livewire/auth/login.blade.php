<div>
    <h1 class="text-xl font-bold mb-4 text-center">{{ __('auth.login_title') }}</h1>

    <form wire:submit="login" class="space-y-4">
        <div>
            <label for="login-email" class="block text-sm mb-1">{{ __('auth.email') }}</label>
            <input id="login-email" type="email" wire:model="email" class="w-full border rounded p-2" autocomplete="email">
            @error('email') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="login-password" class="block text-sm mb-1">{{ __('auth.password') }}</label>
            <input id="login-password" type="password" wire:model="password" class="w-full border rounded p-2" autocomplete="current-password">
            @error('password') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <label for="login-remember" class="flex items-center gap-2 text-sm">
            <input id="login-remember" type="checkbox" wire:model="remember">
            {{ __('auth.remember_me') }}
        </label>

        <button
            type="submit"
            class="w-full min-h-11 bg-brand-red text-white rounded p-2 disabled:opacity-50 disabled:cursor-not-allowed"
            wire:loading.attr="disabled"
            wire:target="login"
        >
            <span wire:loading.remove wire:target="login">{{ __('auth.submit_login') }}</span>
            <span wire:loading wire:target="login">...</span>
        </button>
    </form>

    <p class="text-sm text-center mt-4">
        <a href="{{ route('password.request') }}" class="text-brand-red" wire:navigate>{{ __('auth.forgot_password') }}</a>
    </p>
    <p class="text-sm text-center mt-2">
        {{ __('auth.no_account') }} <a href="{{ route('register') }}" class="text-brand-red" wire:navigate>{{ __('auth.register_link') }}</a>
    </p>
</div>
