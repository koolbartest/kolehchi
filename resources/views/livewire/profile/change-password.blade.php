{{-- بازطراحی صفحهٔ تغییر رمز عبور — همان پس‌زمینهٔ تأییدشدهٔ Dashboard/
     Profile (تصویر ترکیبی Hero با opacity-[0.34] و grayscale-[60%] +
     لایهٔ گرادیان ناوی/Void) تا این صفحه هم بخشی از همان اتمسفر تیره/
     طلایی Kolehchi حس شود، نه یک فرم عمومی جدا از بقیهٔ محصول. منطق/
     Validation کامپوننت (ChangePassword.php) دست‌نخورده است — فقط
     Markup تغییر کرده. --}}
<div class="relative isolate overflow-hidden min-h-screen -mt-4 -mb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:-mb-4 [margin-inline:calc(50%_-_50vw)] bg-gradient-to-br from-navy-surface via-void to-void pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4">
    <div
        class="absolute inset-0 -z-10 bg-cover bg-center bg-no-repeat opacity-[0.34] grayscale-[60%]"
        style="background-image: url('{{ asset('images/landing/reference/hero-composite.jpg') }}')"
        aria-hidden="true"
    ></div>
    <div class="absolute inset-0 -z-10 bg-gradient-to-br from-navy-surface/76 via-void/64 to-void/76" aria-hidden="true"></div>

    <div class="relative max-w-md mx-auto px-4 md:px-6 pt-6 md:pt-8">
        <a
            href="{{ route('profile.edit') }}"
            wire:navigate
            class="inline-flex items-center gap-1.5 text-small text-cream-muted hover:text-gold transition-colors mb-4"
        >
            <x-heroicon-o-arrow-right class="w-4 h-4" aria-hidden="true" />
            {{ __('profile.title') }}
        </a>

        <div class="bg-navy-surface border border-navy-border rounded-2xl shadow-elevated p-5 md:p-6">
            <div class="flex items-center gap-3 mb-5">
                <span class="flex items-center justify-center w-9 h-9 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-lock-closed class="w-4 h-4" aria-hidden="true" />
                </span>
                <h1 class="text-lg font-bold text-cream">{{ __('profile.change_password_title') }}</h1>
            </div>

            {{-- پیام موفقیت — رویداد password-updated که از قبل در
                 ChangePassword::update() ارسال می‌شد اما تا این
                 بازطراحی هیچ شنونده‌ای نداشت. --}}
            <div
                x-data="{ show: false }"
                x-on:password-updated.window="show = true; setTimeout(() => show = false, 3000)"
                x-show="show"
                x-transition
                x-cloak
                role="status"
                class="mb-4 flex items-center gap-2 rounded-lg bg-navy-surface-2 border border-gold/30 text-gold px-4 py-3 text-small font-medium"
            >
                <x-heroicon-o-check-circle class="w-4 h-4 shrink-0" aria-hidden="true" />
                {{ __('profile.password_updated_message') }}
            </div>

            <form wire:submit="update" class="space-y-4">
                <div>
                    <label for="change-password-current" class="block text-small text-cream-muted mb-1.5">{{ __('profile.current_password') }}</label>
                    <input
                        id="change-password-current"
                        type="password"
                        wire:model="current_password"
                        autocomplete="current-password"
                        class="w-full rounded-lg border {{ $errors->has('current_password') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                    >
                    @error('current_password') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="border-t border-navy-border pt-4 space-y-4">
                    <div>
                        <label for="change-password-new" class="block text-small text-cream-muted mb-1.5">{{ __('profile.new_password') }}</label>
                        <input
                            id="change-password-new"
                            type="password"
                            wire:model="password"
                            autocomplete="new-password"
                            class="w-full rounded-lg border {{ $errors->has('password') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        @error('password') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label for="change-password-confirmation" class="block text-small text-cream-muted mb-1.5">{{ __('profile.new_password_confirmation') }}</label>
                        <input
                            id="change-password-confirmation"
                            type="password"
                            wire:model="password_confirmation"
                            autocomplete="new-password"
                            class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                    </div>
                </div>

                <button
                    type="submit"
                    class="w-full min-h-11 bg-gold text-void rounded-lg px-6 py-2.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    wire:loading.attr="disabled"
                    wire:target="update"
                >
                    <span wire:loading.remove wire:target="update">{{ __('profile.update_password') }}</span>
                    <span wire:loading wire:target="update">...</span>
                </button>
            </form>
        </div>
    </div>
</div>
