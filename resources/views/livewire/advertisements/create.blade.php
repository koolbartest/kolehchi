{{-- بازطراحی فرم ثبت آگهی — این بازبینی فقط نوع «مسافر» را بازطراحی
     می‌کند (فشرده، Dropdown وابسته کشور/شهر از دیتاست محلی nnjeim/world،
     بدون title/price/currency). Cargo/Companion عمداً دست‌نخورده مانده‌اند
     — همان Input های متنی آزاد قبلی، فقط اکنون داخل شاخهٔ @else همین
     Template. پس‌زمینه از layouts/app.blade.php (پوشش سراسری White
     Overlay) می‌آید. --}}
<div class="relative isolate overflow-hidden min-h-screen -mt-4 -mb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:-mb-4 [margin-inline:calc(50%_-_50vw)] pb-[calc(4rem+6px+env(safe-area-inset-bottom)+1.5rem)] md:pb-4">
    <div class="relative max-w-2xl mx-auto px-4 md:px-6 pt-6 md:pt-8">
        <div class="bg-navy-surface border border-navy-border rounded-2xl shadow-elevated p-5 md:p-6">
            <h1 class="text-lg font-bold text-cream mb-4">{{ __('advertisements.create_title') }}</h1>

            @error('eligibility')
                <p role="alert" class="mb-4 text-caption text-danger bg-navy-surface-2 border border-danger/40 rounded-lg px-3 py-2">{{ $message }}</p>
            @enderror

            <form wire:submit="save" class="space-y-4">
                <div>
                    <label for="ad-create-type" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_type') }}</label>
                    <select
                        id="ad-create-type"
                        wire:model.live="type"
                        class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                    >
                        <option value="">{{ __('advertisements.type_select_placeholder') }}</option>
                        <option value="cargo">{{ __('advertisements.type_cargo') }}</option>
                        <option value="traveler">{{ __('advertisements.type_traveler') }}</option>
                        <option value="companion">{{ __('advertisements.type_companion') }}</option>
                    </select>
                    @error('type') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                </div>

                @if($type === 'traveler')
                    {{-- فرم فشردهٔ مسافر — بدون title/price/currency، کشور/شهر
                         از Dropdown وابسته محلی. --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="ad-create-origin-country" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.traveler_origin_country_label') }}</label>
                            <select
                                id="ad-create-origin-country"
                                wire:model.live="origin_country"
                                class="w-full rounded-lg border {{ $errors->has('origin_country') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                                <option value="">{{ __('advertisements.traveler_country_placeholder') }}</option>
                                @foreach($this->countries() as $country)
                                    <option value="{{ $country->iso2 }}">{{ $country->name }}</option>
                                @endforeach
                            </select>
                            @error('origin_country') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="ad-create-origin-city" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_origin_city') }}</label>
                            <select
                                id="ad-create-origin-city"
                                wire:model.live="origin_city"
                                @if($origin_country === '') disabled @endif
                                class="w-full rounded-lg border {{ $errors->has('origin_city') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <option value="">{{ $origin_country === '' ? __('advertisements.traveler_city_placeholder') : __('advertisements.traveler_city_select_placeholder') }}</option>
                                @if($origin_country !== '')
                                    @foreach($this->originCities() as $city)
                                        <option value="{{ $city->name }}">{{ $city->name }}</option>
                                    @endforeach
                                @endif
                            </select>
                            @error('origin_city') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="ad-create-destination-country" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.traveler_destination_country_label') }}</label>
                            <select
                                id="ad-create-destination-country"
                                wire:model.live="destination_country"
                                class="w-full rounded-lg border {{ $errors->has('destination_country') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                                <option value="">{{ __('advertisements.traveler_country_placeholder') }}</option>
                                @foreach($this->countries() as $country)
                                    <option value="{{ $country->iso2 }}">{{ $country->name }}</option>
                                @endforeach
                            </select>
                            @error('destination_country') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="ad-create-destination-city" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_destination_city') }}</label>
                            <select
                                id="ad-create-destination-city"
                                wire:model.live="destination_city"
                                @if($destination_country === '') disabled @endif
                                class="w-full rounded-lg border {{ $errors->has('destination_city') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <option value="">{{ $destination_country === '' ? __('advertisements.traveler_city_placeholder') : __('advertisements.traveler_city_select_placeholder') }}</option>
                                @if($destination_country !== '')
                                    @foreach($this->destinationCities() as $city)
                                        <option value="{{ $city->name }}">{{ $city->name }}</option>
                                    @endforeach
                                @endif
                            </select>
                            @error('destination_city') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="ad-create-travel-date" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_travel_date') }}</label>
                            <input
                                id="ad-create-travel-date"
                                type="date"
                                wire:model="travel_date"
                                class="w-full rounded-lg border {{ $errors->has('travel_date') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('travel_date') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="ad-create-airline" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_airline') }}</label>
                            <input
                                id="ad-create-airline"
                                type="text"
                                wire:model="airline"
                                class="w-full rounded-lg border {{ $errors->has('airline') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('airline') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="ad-create-description" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_description') }}</label>
                        <textarea
                            id="ad-create-description"
                            wire:model="description"
                            rows="3"
                            class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        ></textarea>
                        @error('description') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>
                @else
                    {{-- Cargo/Companion — کاملاً دست‌نخورده (همان فیلدهای قبلی). --}}
                    <div>
                        <label for="ad-create-title" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_title') }}</label>
                        <input
                            id="ad-create-title"
                            type="text"
                            wire:model="title"
                            class="w-full rounded-lg border {{ $errors->has('title') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        @error('title') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="ad-create-description" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_description') }}</label>
                        <textarea
                            id="ad-create-description"
                            wire:model="description"
                            rows="4"
                            class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        ></textarea>
                        @error('description') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="ad-create-origin-country" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_origin_country') }}</label>
                            <input
                                id="ad-create-origin-country"
                                type="text"
                                wire:model="origin_country"
                                maxlength="2"
                                class="w-full rounded-lg border {{ $errors->has('origin_country') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('origin_country') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="ad-create-origin-city" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_origin_city') }}</label>
                            <input
                                id="ad-create-origin-city"
                                type="text"
                                wire:model="origin_city"
                                class="w-full rounded-lg border {{ $errors->has('origin_city') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('origin_city') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="ad-create-destination-country" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_destination_country') }}</label>
                            <input
                                id="ad-create-destination-country"
                                type="text"
                                wire:model="destination_country"
                                maxlength="2"
                                class="w-full rounded-lg border {{ $errors->has('destination_country') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('destination_country') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="ad-create-destination-city" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_destination_city') }}</label>
                            <input
                                id="ad-create-destination-city"
                                type="text"
                                wire:model="destination_city"
                                class="w-full rounded-lg border {{ $errors->has('destination_city') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('destination_city') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>

                    <div>
                        <label for="ad-create-travel-date" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_travel_date') }}</label>
                        <input
                            id="ad-create-travel-date"
                            type="date"
                            wire:model="travel_date"
                            class="w-full rounded-lg border {{ $errors->has('travel_date') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                        >
                        @error('travel_date') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="ad-create-price" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_price') }}</label>
                            <input
                                id="ad-create-price"
                                type="number"
                                step="0.01"
                                min="0"
                                wire:model="price"
                                class="w-full rounded-lg border {{ $errors->has('price') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('price') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                        <div>
                            <label for="ad-create-currency" class="block text-small text-cream-muted mb-1.5">{{ __('advertisements.field_currency') }}</label>
                            <input
                                id="ad-create-currency"
                                type="text"
                                wire:model="currency"
                                maxlength="3"
                                class="w-full rounded-lg border {{ $errors->has('currency') ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            >
                            @error('currency') <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
                        </div>
                    </div>
                @endif

                <div class="flex flex-wrap items-center gap-4 pt-2">
                    <button
                        type="submit"
                        class="min-h-11 bg-gold text-void rounded-lg px-6 py-2.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                        wire:loading.attr="disabled"
                        wire:target="save"
                    >
                        <span wire:loading.remove wire:target="save">{{ __('advertisements.create_submit') }}</span>
                        <span wire:loading wire:target="save">...</span>
                    </button>
                    <a href="{{ route('advertisements.mine') }}" wire:navigate class="inline-flex items-center min-h-11 text-small text-cream-muted hover:text-cream transition-colors">
                        {{ __('advertisements.create_cancel') }}
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>
