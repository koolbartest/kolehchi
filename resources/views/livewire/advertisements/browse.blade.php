{{-- بازطراحی بصری فهرست عمومی آگهی‌ها — همان سیستم تیره/طلایی که برای فرم
     ثبت آگهی و صف مدیریت آگهی تأیید شد (navy-surface/navy-border/cream/gold).
     پس‌زمینه از layouts/app.blade.php (پوشش سراسری White Overlay) می‌آید و
     اینجا دست‌نخورده می‌ماند — این View فقط سطح خودش (فیلترها/کارت‌ها) را
     به رنگ‌های Opaque/خوانا تغییر می‌دهد. کشور/شهر مبدأ و مقصد از همان دو
     Component مشترکی می‌آیند که فرم ثبت آگهی ساخت (رجوع به docblock
     Browse.php) — هرگز کپی‌شده، و خودِ آن دو Component عمداً دست‌نخورده
     می‌مانند (قبلاً برای Create تأیید شده‌اند).

     Draft در برابر Applied (رجوع کامل به docblock Browse.php) — کشور/شهر
     (از طریق $wire.set() داخلی دو Component بالا) و نوع (از طریق
     wire:click="$set(...)" پایین‌تر) همچنان بی‌درنگ‌اند اما فقط ظاهر خودِ
     فرم (نمایش/پاک‌شدن تاریخ، فهرست شهر Scoped) را کنترل می‌کنند — نتایج
     فقط با کلیک صریح دکمهٔ «جستجو» (search()) عوض می‌شوند. تاریخ سفر عمداً
     wire:model (بدون .live) است، نه چون رفتارش با بقیه فرق دارد، بلکه چون
     هیچ بخش دیگری از UI به تغییر بی‌درنگ آن وابسته نیست — مقدارش همراه
     همان درخواست «جستجو» به سرور می‌رسد.

     بازبینی کنتراست (این مرحله) — رنگ Label/Placeholder دو Component
     مشترک را خودشان با کلاس‌های ثابت تعیین می‌کنند؛ رفع کم‌کنتراستی آن‌ها
     فقط داخل همین صفحه، با یک Override CSS محدود به کلاس ad-browse-filters
     پایین‌تر انجام شده — بدون هیچ تغییری در خودِ دو فایل Component. --}}
<div class="ad-browse-page">
    <h1 class="text-h2 md:text-h1 font-bold text-cream mb-6">{{ __('advertisements.browse_title') }}</h1>

    <div class="ad-browse-filters bg-navy-surface border border-navy-border rounded-xl p-4 mb-6 space-y-4">
        <div>
            <span id="ad-browse-type-label" class="block text-small text-cream mb-1.5">{{ __('advertisements.filter_type') }}</span>
            {{-- سلکتور تفکیک‌شدهٔ فشرده (Segmented Control) به‌جای <select> کوچک
                 قبلی — گزینهٔ فعال با پس‌زمینهٔ طلایی روشن/متن ناوی تیره
                 (کنتراست بسیار بالا، فوراً قابل‌تشخیص)، غیرفعال با سطح ناوی و
                 متن Cream کامل. wire:click="$set(...)" همان Property Draft
                 «type» را می‌نویسد — نتایج فقط با «جستجو» عوض می‌شوند، اما
                 نمایش/پاک‌شدن فیلد تاریخ همچنان فوری است (رجوع به
                 Browse::updatedType()). --}}
            <div
                id="ad-browse-type"
                role="group"
                aria-labelledby="ad-browse-type-label"
                class="grid grid-cols-2 sm:grid-cols-4 gap-2"
            >
                @foreach([
                    '' => __('advertisements.filter_type_all'),
                    'traveler' => __('advertisements.type_traveler'),
                    'cargo' => __('advertisements.type_cargo'),
                    'companion' => __('advertisements.type_companion'),
                ] as $typeValue => $typeLabel)
                    <button
                        type="button"
                        wire:click="$set('type', '{{ $typeValue }}')"
                        wire:key="ad-browse-type-opt-{{ $typeValue ?: 'all' }}"
                        aria-pressed="{{ $type === $typeValue ? 'true' : 'false' }}"
                        class="rounded-lg px-3 py-2.5 text-small text-center transition-colors {{ $type === $typeValue ? 'ad-browse-type-active font-bold shadow-elevated border' : 'bg-navy-surface-2 text-cream font-medium border border-navy-border hover:border-gold/50' }}"
                    >
                        {{ $typeLabel }}
                    </button>
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <x-advertisements.country-select
                id="ad-browse-origin-country"
                wire-model="originCountry"
                :value="$originCountry"
                :label="__('advertisements.traveler_origin_country_label')"
                :countries="$this->countries()->map(fn ($c) => ['value' => $c->iso2, 'label' => $c->name])->values()"
                :placeholder="__('advertisements.traveler_country_placeholder')"
            />
            <x-advertisements.city-select
                id="ad-browse-origin-city"
                wire-model="originCity"
                query-wire-model="originCityQuery"
                :value="$originCity"
                :label="__('advertisements.field_origin_city')"
                :cities="$this->originCities()"
                :disabled="$originCountry === ''"
                :placeholder="$originCountry === '' ? __('advertisements.traveler_city_placeholder') : __('advertisements.traveler_city_select_placeholder')"
                :search-placeholder="__('advertisements.traveler_city_search_placeholder')"
                wire-key="browse-origin-city-select-{{ $originCountry }}"
            />
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <x-advertisements.country-select
                id="ad-browse-destination-country"
                wire-model="destinationCountry"
                :value="$destinationCountry"
                :label="__('advertisements.traveler_destination_country_label')"
                :countries="$this->countries()->map(fn ($c) => ['value' => $c->iso2, 'label' => $c->name])->values()"
                :placeholder="__('advertisements.traveler_country_placeholder')"
            />
            <x-advertisements.city-select
                id="ad-browse-destination-city"
                wire-model="destinationCity"
                query-wire-model="destinationCityQuery"
                :value="$destinationCity"
                :label="__('advertisements.field_destination_city')"
                :cities="$this->destinationCities()"
                :disabled="$destinationCountry === ''"
                :placeholder="$destinationCountry === '' ? __('advertisements.traveler_city_placeholder') : __('advertisements.traveler_city_select_placeholder')"
                :search-placeholder="__('advertisements.traveler_city_search_placeholder')"
                wire-key="browse-destination-city-select-{{ $destinationCountry }}"
            />
        </div>

        @if(in_array($type, ['traveler', 'companion'], true))
            <div class="sm:w-1/2 sm:pr-2">
                <label for="ad-browse-travel-date" class="block text-small text-cream mb-1.5">{{ __('advertisements.field_travel_date') }}</label>
                <input
                    id="ad-browse-travel-date"
                    type="date"
                    wire:model="travelDate"
                    class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2.5 text-body text-cream focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                >
            </div>
        @endif

        @php
            // فقط برای رنگ دکمهٔ «جستجو» — دو شرط با هم، نه فقط یکی:
            // ۱) hasSearched === true (Browse::$hasSearched — «آیا نتایج
            //    فعلی واقعاً حاصل یک اقدام Apply صریح‌اند؟» — هم search()
            //    و هم resetFilters() این را true می‌کنند، چون Reset خودش
            //    یک اقدام Apply است، نه یک پاک‌سازی صرف؛ فقط بارگذاری اولیه
            //    false است، چون هنوز هیچ اقدام Apply ای انجام نشده).
            // ۲) همان Draft همچنان دقیقاً با آخرین Applied یکسان است (اگر
            //    کاربر بعد از آن چیزی را عوض کند، hasSearched توسط
            //    Browse::updating() بلافاصله false می‌شود، پس این شرط دوم
            //    عملاً یک تضمین اضافه/مستقل است، نه تنها راه رسیدن به
            //    Dark). هر دو طرف مقایسه همیشه string هستند (هرگز null)،
            //    پس === برای نرمال‌سازی «خالی» کافی است.
            $isSearchApplied = $hasSearched
                && $type === $appliedType
                && $originCountry === $appliedOriginCountry
                && $originCity === $appliedOriginCity
                && $destinationCountry === $appliedDestinationCountry
                && $destinationCity === $appliedDestinationCity
                && $travelDate === $appliedTravelDate;
        @endphp

        {{-- دکمهٔ اصلی «جستجو» — تنها نقطه‌ای که Draft را به Applied کپی و
             نتایج را واقعاً Query می‌کند (رجوع به Browse::search()). Reset
             کنار آن، ثانویه اما هم‌اندازه (همان Grid دو‌ستونهٔ Responsive،
             نه Flex با عرض خودکار — تا هرگز یکی از دیگری بزرگ‌تر نشود).
             رنگ هر دو از قوانین Scoped پایین‌تر می‌آید، نه از Utility های
             رنگی Tailwind — همان دلیل ad-browse-type-active: تضمین مستقل از
             وضعیت Build. جستجو فقط وقتی زرد است که $isSearchApplied باشد —
             یعنی نتایج فعلی واقعاً حاصل یک «جستجو» یا «Reset» هستند و از آن
             موقع هیچ فیلد Draft ای عوض نشده. فقط بارگذاری اولیه عمداً
             تیره است؛ بلافاصله بعد از Reset، دکمه زرد می‌ماند/می‌شود، چون
             Reset خودش یک اقدام Apply است (رجوع به docblock
             Browse::resetFilters()). --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2">
            <button
                type="button"
                wire:click="search"
                wire:loading.attr="disabled"
                wire:target="search"
                class="{{ $isSearchApplied ? 'ad-browse-search-btn' : 'ad-browse-search-btn-idle' }} w-full inline-flex items-center justify-center gap-2 rounded-lg font-bold px-6 py-3 text-body border transition-colors {{ $isSearchApplied ? 'shadow-elevated' : '' }} disabled:cursor-not-allowed"
            >
                <x-heroicon-o-magnifying-glass class="w-4 h-4 shrink-0" aria-hidden="true" />
                {{ __('advertisements.search_submit') }}
            </button>
            <button
                type="button"
                wire:click="resetFilters"
                wire:loading.attr="disabled"
                wire:target="resetFilters"
                class="ad-browse-reset-btn w-full inline-flex items-center justify-center gap-2 rounded-lg font-bold px-6 py-3 text-body border transition-colors disabled:cursor-not-allowed"
            >
                <x-heroicon-o-x-mark class="w-4 h-4 shrink-0" aria-hidden="true" />
                {{ __('advertisements.filter_reset') }}
            </button>
        </div>
    </div>

    {{-- Phase 18E — search banner sponsor placement slot; renders nothing when no ad is currently eligible --}}
    <div class="mb-6">
        <livewire:commercial-advertisements.placement-slot placement="search_banner" />
    </div>

    <div wire:loading class="mb-4" wire:target="search, resetFilters, gotoPage">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4" role="status" aria-label="{{ __('common.loading_label') }}">
            @for($i = 0; $i < 3; $i++)
                <div class="border border-navy-border rounded-xl p-4 bg-navy-surface animate-pulse space-y-3">
                    <div class="h-3 w-16 bg-navy-surface-2 rounded"></div>
                    <div class="h-4 w-3/4 bg-navy-surface-2 rounded"></div>
                    <div class="h-3 w-full bg-navy-surface-2 rounded"></div>
                    <div class="h-3 w-2/3 bg-navy-surface-2 rounded"></div>
                </div>
            @endfor
        </div>
    </div>

    @if($advertisements->isEmpty())
        <div class="bg-navy-surface border border-navy-border rounded-xl p-8 text-center text-cream">
            {{ __('advertisements.no_results') }}
        </div>
    @else
        @php
            $typeBadgeIcon = [
                'cargo' => 'truck',
                'traveler' => 'paper-airplane',
                'companion' => 'heart',
            ];

            // Slice 2 (Option B follow-up) — mapping from an organic
            // Advertisement's own `type` to its matching
            // CommercialAdvertisementPlacement listing slot. Reused for
            // every in-feed sponsored slot below via $inFeedPlacementByType[
            // $advertisement->type], regardless of the active Browse type
            // filter (Traveler/Cargo/Companion/All) — the exact same
            // type-to-placement mapping Advertisements\Show already uses
            // via $advertisement->type.'_listing'. This replaced Slice 2's
            // original cut (a single page-level placement keyed to
            // $appliedType), which left the "All" filter's mixed-type grid
            // with no in-feed slot at all, since no single placement
            // represents "any listing". Deriving the placement from the
            // organic card immediately preceding each slot works
            // identically for a filtered view (every card already shares
            // the filter's type) and for "All" (each slot's placement
            // simply matches whichever card happens to land on a
            // multiple-of-5 position) — still no new enum case, no
            // migration.
            $inFeedPlacementByType = [
                \App\Models\Advertisement::TYPE_CARGO => 'cargo_listing',
                \App\Models\Advertisement::TYPE_TRAVELER => 'traveler_listing',
                \App\Models\Advertisement::TYPE_COMPANION => 'companion_listing',
            ];
        @endphp
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach($advertisements as $advertisement)
                <a
                    href="{{ route('advertisements.show', $advertisement) }}"
                    wire:navigate
                    class="block bg-navy-surface border border-navy-border rounded-xl p-4 hover:border-gold/50 transition-colors"
                    wire:key="ad-{{ $advertisement->id }}"
                >
                    <div class="flex items-center gap-1.5 text-caption font-medium text-gold mb-2">
                        <x-dynamic-component :component="'heroicon-o-'.($typeBadgeIcon[$advertisement->type] ?? 'tag')" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                        {{ __('advertisements.type_'.$advertisement->type) }}
                    </div>

                    <p class="text-body text-cream font-medium mb-1 break-words">
                        {{ __('advertisements.route_line', [
                            'from' => trim(collect([$advertisement->origin_city, $countryNames[$advertisement->origin_country] ?? $advertisement->origin_country])->filter()->implode('، ')) ?: '-',
                            'to' => trim(collect([$advertisement->destination_city, $countryNames[$advertisement->destination_country] ?? $advertisement->destination_country])->filter()->implode('، ')) ?: '-',
                        ]) }}
                    </p>

                    @if($advertisement->travel_date)
                        <p class="flex items-center gap-1.5 text-caption text-cream/85 mb-1">
                            <x-heroicon-o-calendar class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                            {{ __('advertisements.travel_date_label') }}: {{ $advertisement->travel_date->format('Y-m-d') }}
                        </p>
                    @endif

                    @if($advertisement->airline)
                        <p class="flex items-center gap-1.5 text-caption text-cream/85 mb-1">
                            <x-heroicon-o-paper-airplane class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                            {{ __('advertisements.card_airline_label') }}: {{ $advertisement->airline }}
                        </p>
                    @endif

                    @if($advertisement->description)
                        <p class="text-caption text-cream/85 mt-2 line-clamp-2">{{ $advertisement->description }}</p>
                    @endif
                </a>

                {{--
                    Slice 2 — exactly one sponsored slot after every 5th
                    organic card on the currently rendered page ($loop is
                    scoped to *this* page's items, so this naturally resets
                    per page rather than counting across the paginator's
                    total). Never touches $advertisements (the
                    LengthAwarePaginator itself) — purely an extra element
                    interleaved into the rendered grid, so paginator
                    total/links()/page size/organic ordering are all
                    untouched. col-span-full so it reads as a distinct,
                    full-width row rather than competing for a grid cell
                    with organic cards. PlacementSlot resolves/rotates the
                    eligible campaign itself (CommercialAdvertisementQueryService::
                    eligibleForPlacement()'s existing weighted-random
                    selection) — no selection logic is duplicated here; a
                    unique :key per slot is required only so Livewire can
                    track multiple independent instances of the same
                    component on one page, not to influence which campaign
                    is chosen. $advertisement here is still the card this
                    slot immediately follows (see $inFeedPlacementByType's
                    own comment above) — every organic Advertisement's
                    `type` is always one of exactly cargo/traveler/companion
                    (Advertisement::TYPES), so the `?? null` fallback below
                    only guards against a future new type being added there
                    without a matching case here; it is not reachable today.
                --}}
                @if(isset($inFeedPlacementByType[$advertisement->type]) && $loop->iteration % 5 === 0)
                    <div class="sm:col-span-2 lg:col-span-3">
                        <livewire:commercial-advertisements.placement-slot
                            :placement="$inFeedPlacementByType[$advertisement->type]"
                            :key="'browse-sponsored-'.$inFeedPlacementByType[$advertisement->type].'-'.$loop->iteration"
                        />
                    </div>
                @endif
            @endforeach
        </div>

        <div class="mt-4">{{ $advertisements->links() }}</div>
    @endif

    {{--
        بازبینی کنتراست فقط برای فهرست عمومی — دو Component مشترک
        country-select/city-select (رجوع به resources/views/components/advertisements/)
        عمداً دست‌نخورده می‌مانند (قبلاً برای Create تأیید شده‌اند) و رنگ
        Label/Placeholder را خودشان با کلاس‌های ثابت (text-cream-muted،
        text-cream/50) تعیین می‌کنند. این بلوک فقط همان رنگ‌ها را — منحصراً
        داخل .ad-browse-filters (یعنی فقط همین صفحه) — با !important روشن‌تر
        می‌کند؛ در جای دیگری از سایت (از جمله خودِ Create) هیچ اثری ندارد.
        Label ها کاملاً Solid (بدون کاهش Alpha) — تأکید صریح این مرحله که
        نسخهٔ قبلی (rgba در ۰٫۹۲) هنوز به اندازهٔ کافی روشن نبود.
    --}}
    <style>
        .ad-browse-filters label {
            color: #F5F3EE !important;
        }
        .ad-browse-filters .text-cream\/50 {
            color: rgba(245, 243, 238, 0.8) !important;
        }
        .ad-browse-filters .placeholder\:text-cream\/50::placeholder {
            color: rgba(245, 243, 238, 0.8) !important;
        }
        .ad-browse-filters button:disabled {
            opacity: 0.85 !important;
        }

        /*
            بازبینی پالت (این مرحله) — سطوح تیرهٔ سراسری سایت
            (navy-surface #12151F / navy-surface-2 #1B1F2C / navy-border
            #2A2F3D در resources/css/app.css، مشترک با Create/Admin/Landing
            و عمداً دست‌نخورده) روی همین صفحهٔ عمومی بیش از حد به سیاه
            نزدیک‌اند. این سه قانون، دقیقاً همان الگوی بالا (Override
            محدود به این View، بدون هیچ تغییری در فایل مشترک) را برای رنگ
            خودِ سطوح تکرار می‌کند — منحصراً زیر ریشهٔ .ad-browse-page (یعنی
            این صفحه)، حتی وقتی همین کلاس‌های Utility داخل دو Component
            مشترک کشور/شهر رندر شوند؛ خودِ دو فایل Component و مقدار
            Variable سراسری هیچ‌کدام تغییر نکرده‌اند، فقط رنگ نهایی روی این
            صفحه، به سمت ناوی عمیق (نه سیاه) شیفت کرده.
        */
        .ad-browse-page .bg-navy-surface {
            background-color: #142033 !important;
        }
        .ad-browse-page .border-navy-border {
            border-color: #2A3B55 !important;
        }
        .ad-browse-page .bg-navy-surface-2 {
            background-color: #1A2940 !important;
        }

        /*
            گارد صریح رنگ‌های تعاملی این صفحه — عمداً Hex مستقیم (نه
            Utility رنگی Tailwind مثل bg-gold-light) تا رنگ هرگز به وضعیت
            Build وابسته نباشد (رجوع به بازبینی قبلی: یک Build قدیمی باعث
            «سیاه‌نمایی» گزینهٔ فعال شده بود، نه تعارض واقعی Specificity).

            - ad-browse-type-active: زرد گرم انتخاب نوع آگهی — یک وضعیت
              SELECTION پایدار (تا وقتی کاربر گزینهٔ دیگری بزند، فعال
              می‌ماند)، نه یک بازخورد لحظه‌ای.
            - ad-browse-search-btn: اقدام اصلی (Primary) — وقتی نتایج فعلی
              واقعاً حاصل یک «جستجو» یا «Reset» هستند و از آن موقع هیچ
              Draft ای عوض نشده زرد است ($isSearchApplied در Blade =
              Browse::$hasSearched + تطابق Draft/Applied). فقط بارگذاری
              اولیه عمداً تیره است (hasSearched=false)؛ بلافاصله بعد از
              Reset دکمه زرد می‌ماند/می‌شود، چون Reset خودش یک اقدام Apply
              است (رجوع به docblock Browse::resetFilters()). در غیر این
              صورت از ad-browse-search-btn-idle استفاده می‌شود که دقیقاً
              همان ظاهر تیرهٔ Reset را دارد. حتی فشردن لحظه‌ای (:active) روی حالت
              Idle هم یک بازخورد زرد موقت می‌دهد (دقیقاً مثل Reset)، اما
              رنگ واقعی/پایدار بعد از تکمیل search() از سرور می‌آید، نه از
              این بازخورد لمسی.
            - ad-browse-reset-btn: اقدام ثانویه (Secondary) — تیره/ناوی به‌طور
              پیش‌فرض، فقط طی لحظهٔ فشردن (:active واقعی مرورگر، نه یک کلاس
              دستی) موقتاً زرد می‌شود و بلافاصله با رهاکردن دکمه به حالت
              تیره برمی‌گردد — هرگز دائمی زرد نمی‌ماند.

            بازبینی پالت (این مرحله) — «تیره» یعنی ناوی عمیق (#0F1928)، نه
            سیاه؛ هر متن روی زمینهٔ زرد (هم انتخاب نوع، هم دکمهٔ جستجوی
            فعال، هم فلاش لحظه‌ای فشردن) هم از #0A0C13 (تقریباً سیاه) به
            #0D1726 (ناوی خیلی تیره) تغییر کرده — حتی خودِ متن روی زرد باید
            هویت ناوی را حفظ کند، نه سیاه محض.
        */
        .ad-browse-filters .ad-browse-type-active {
            background-color: #F2D45C !important;
            color: #0D1726 !important;
            border-color: #F2D45C !important;
        }

        .ad-browse-filters .ad-browse-search-btn {
            background-color: #F2D45C !important;
            color: #0D1726 !important;
            border-color: #F2D45C !important;
        }
        .ad-browse-filters .ad-browse-search-btn:hover {
            background-color: #F6DE7E !important;
        }
        .ad-browse-filters .ad-browse-search-btn:active {
            background-color: #D9B94E !important;
        }

        .ad-browse-filters .ad-browse-search-btn-idle {
            background-color: #0F1928 !important;
            color: #F5F3EE !important;
            border-color: #2A3B55 !important;
        }
        .ad-browse-filters .ad-browse-search-btn-idle:hover {
            background-color: #142033 !important;
        }
        .ad-browse-filters .ad-browse-search-btn-idle:active {
            background-color: #F2D45C !important;
            color: #0D1726 !important;
            border-color: #F2D45C !important;
        }

        .ad-browse-filters .ad-browse-reset-btn {
            background-color: #0F1928 !important;
            color: #F5F3EE !important;
            border-color: #2A3B55 !important;
        }
        .ad-browse-filters .ad-browse-reset-btn:hover {
            background-color: #142033 !important;
        }
        .ad-browse-filters .ad-browse-reset-btn:active {
            background-color: #F2D45C !important;
            color: #0D1726 !important;
            border-color: #F2D45C !important;
        }
    </style>
</div>
