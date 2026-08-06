<div>
    <h1 class="text-xl font-bold mb-4 text-center">{{ __('auth.register_title') }}</h1>

    <form wire:submit="register" class="space-y-4">
        @error('rate_limit') <p role="alert" class="text-brand-red text-sm">{{ $message }}</p> @enderror
        <div>
            <label for="register-name" class="block text-sm mb-1">{{ __('auth.name') }}</label>
            <input id="register-name" type="text" wire:model="name" class="w-full border rounded p-2" autocomplete="name">
            @error('name') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="register-email" class="block text-sm mb-1">{{ __('auth.email') }}</label>
            <input id="register-email" type="email" wire:model="email" class="w-full border rounded p-2" autocomplete="email">
            @error('email') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="register-phone" class="block text-sm mb-1">{{ __('auth.phone') }}</label>
            <input id="register-phone" type="tel" wire:model="phone" class="w-full border rounded p-2" autocomplete="tel">
            @error('phone') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="register-password" class="block text-sm mb-1">{{ __('auth.password') }}</label>
            <input id="register-password" type="password" wire:model="password" class="w-full border rounded p-2" autocomplete="new-password">
            @error('password') <p role="alert" class="text-brand-red text-sm mt-1">{{ $message }}</p> @enderror
        </div>

        <div>
            <label for="register-password-confirmation" class="block text-sm mb-1">{{ __('auth.password_confirmation') }}</label>
            <input id="register-password-confirmation" type="password" wire:model="password_confirmation" class="w-full border rounded p-2" autocomplete="new-password">
        </div>

        <button
            type="submit"
            class="w-full min-h-11 bg-brand-red text-white rounded p-2 disabled:opacity-50 disabled:cursor-not-allowed"
            wire:loading.attr="disabled"
            wire:target="register"
        >
            <span wire:loading.remove wire:target="register">{{ __('auth.submit_register') }}</span>
            <span wire:loading wire:target="register">...</span>
        </button>
    </form>

    <p class="text-sm text-center mt-4">
        {{ __('auth.have_account') }} <a href="{{ route('login') }}" class="text-brand-red" wire:navigate>{{ __('auth.login_link') }}</a>
    </p>
</div>
