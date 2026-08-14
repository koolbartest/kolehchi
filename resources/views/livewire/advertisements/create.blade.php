{{-- بازطراحی فرم ثبت آگهی — هر سه نوع (مسافر/بار/همسفر) اکنون فشرده‌اند و
     هیچ‌کدام title/price/currency را از کاربر نمی‌خواهند (رجوع به
     Create::save() برای تولید خودکار عنوان). کشور/شهر از دو Component
     مشترک (resources/views/components/advertisements/{country,city}-select.blade.php)
     می‌آیند — هرگز کپی‌شده در سه‌جا. پس‌زمینه از layouts/app.blade.php
     (پوشش سراسری White Overlay) می‌آید. --}}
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

                @if($type === '')
                    {{-- هنوز نوعی انتخاب نشده — هیچ فرم عمومی/پیش‌فرضی نمایش
                         داده نمی‌شود، فقط یک پیام راهنمای فشرده. --}}
                    <p class="text-small text-cream-muted">{{ __('advertisements.create_select_type_prompt') }}</p>
                @else
                    {{-- هر سه نوع اکنون دقیقاً همان کشور/شهر مبدأ+مقصد را
                         دارند (Cargo هم شهر می‌خواهد — بازبینی این مرحله).
                         فقط ردیف تاریخ/ایرلاین مخصوص Traveler/Companion است
                         (Cargo آن را ندارد). عنوان داخلی: Cargo از شهر مبدأ/
                         مقصد بدون تاریخ (generateCargoTitle())، Traveler/
                         Companion از شهر مبدأ/مقصد + تاریخ (generateRouteTitle()). --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-advertisements.country-select
                            id="ad-create-origin-country"
                            wire-model="origin_country"
                            :value="$origin_country"
                            :label="__('advertisements.traveler_origin_country_label')"
                            :countries="$this->countries()->map(fn ($c) => ['value' => $c->iso2, 'label' => $c->name])->values()"
                            :placeholder="__('advertisements.traveler_country_placeholder')"
                        />
                        <x-advertisements.city-select
                            id="ad-create-origin-city"
                            wire-model="origin_city"
                            query-wire-model="originCityQuery"
                            :value="$origin_city"
                            :label="__('advertisements.field_origin_city')"
                            :cities="$this->originCities()"
                            :disabled="$origin_country === ''"
                            :placeholder="$origin_country === '' ? __('advertisements.traveler_city_placeholder') : __('advertisements.traveler_city_select_placeholder')"
                            :search-placeholder="__('advertisements.traveler_city_search_placeholder')"
                            wire-key="origin-city-select-{{ $origin_country }}"
                        />
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <x-advertisements.country-select
                            id="ad-create-destination-country"
                            wire-model="destination_country"
                            :value="$destination_country"
                            :label="__('advertisements.traveler_destination_country_label')"
                            :countries="$this->countries()->map(fn ($c) => ['value' => $c->iso2, 'label' => $c->name])->values()"
                            :placeholder="__('advertisements.traveler_country_placeholder')"
                        />
                        <x-advertisements.city-select
                            id="ad-create-destination-city"
                            wire-model="destination_city"
                            query-wire-model="destinationCityQuery"
                            :value="$destination_city"
                            :label="__('advertisements.field_destination_city')"
                            :cities="$this->destinationCities()"
                            :disabled="$destination_country === ''"
                            :placeholder="$destination_country === '' ? __('advertisements.traveler_city_placeholder') : __('advertisements.traveler_city_select_placeholder')"
                            :search-placeholder="__('advertisements.traveler_city_search_placeholder')"
                            wire-key="destination-city-select-{{ $destination_country }}"
                        />
                    </div>

                    @if($type !== 'cargo')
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
                    @endif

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
