<div class="-mt-4 -mb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:-mb-4 [margin-inline:calc(50%_-_50vw)] pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4">
    <div class="max-w-[640px] mx-auto px-4 md:px-6 pt-6 md:pt-8">
        <div class="text-center mb-6">
            <h1 class="text-xl font-bold text-cream mb-2">{{ __('profile.completion_title') }}</h1>
            <p class="text-small text-cream-muted">{{ __('profile.completion_required_message') }}</p>
        </div>

        <x-onboarding-gate-notice />

        <form wire:submit="save">
            <div class="rounded-2xl bg-navy-surface border border-navy-border shadow-elevated p-4 md:p-6 space-y-5">
                <div class="space-y-4">
                    <div>
                        <label for="complete-phone" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.phone') }}</label>
                        <input
                            id="complete-phone"
                            type="tel"
                            wire:model="phone"
                            class="w-full rounded-lg border {{ $errors->has('phone') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        @error('phone') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="complete-country-code" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.country') }}</label>
                            <input
                                id="complete-country-code"
                                type="text"
                                wire:model="country_code"
                                maxlength="2"
                                class="w-full rounded-lg border {{ $errors->has('country_code') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('country_code') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="complete-city" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.city') }} <span class="text-cream-muted">({{ __('profile.optional') }})</span></label>
                            <input
                                id="complete-city"
                                type="text"
                                wire:model="city"
                                class="w-full rounded-lg border {{ $errors->has('city') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('city') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="complete-name" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.display_name') }} <span class="text-cream-muted">({{ __('profile.optional') }})</span></label>
                        <input
                            id="complete-name"
                            type="text"
                            wire:model="name"
                            class="w-full rounded-lg border {{ $errors->has('name') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        @error('name') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="complete-address" class="block text-small font-medium text-cream-muted mb-1.5">{{ __('profile.address') }} <span class="text-cream-muted">({{ __('profile.optional') }})</span></label>
                        <input
                            id="complete-address"
                            type="text"
                            wire:model="address"
                            class="w-full rounded-lg border {{ $errors->has('address') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        <p class="mt-1.5 text-caption text-cream-muted">{{ __('profile.address_private_note') }}</p>
                        @error('address') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div class="border-t border-navy-border pt-4 flex justify-end">
                    <button
                        type="submit"
                        class="w-full sm:w-auto min-h-11 bg-gold text-void rounded-lg px-6 py-2.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                        wire:loading.attr="disabled"
                        wire:target="save"
                    >
                        <span wire:loading.remove wire:target="save">{{ __('profile.completion_submit') }}</span>
                        <span wire:loading wire:target="save">...</span>
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
