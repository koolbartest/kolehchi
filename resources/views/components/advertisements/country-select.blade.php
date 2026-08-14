{{--
    انتخاب‌گر جست‌وجوپذیر فشردهٔ کشور — مشترک بین سه فرم Traveler/Companion/
    Cargo (رجوع به resources/js/app.js برای منطق Alpine). فقط UI؛ مقدار
    نهایی همچنان از طریق $wire.set() روی Property واقعی Livewire
    ($wireModel) نوشته می‌شود — بدون هیچ مسیر ذخیره‌سازی/Validation تازه.
    $errors به‌صورت سراسری در همهٔ View ها (از جمله این Component) در
    دسترس است (Laravel ShareErrorsFromSession) — نیازی به پاس‌دادن صریح
    آن نیست.

    جست‌وجو یک Input متنی واقعی و همیشه‌قابل‌مشاهده داخل منوی باز است —
    نه بافر Type-ahead روی خودِ دکمه مثل Select بومی مرورگر که چند ثانیه
    بعد خودش پاک می‌شود. متن تایپ‌شده تا انتخاب/پاک‌کردن صریح/Reset کشور
    باقی می‌ماند (رجوع به localSearchSelect در app.js).
--}}
@props([
    'id',
    'wireModel',
    'value' => '',
    'label',
    'countries',
    'placeholder',
])

<div>
    <label for="{{ $id }}" class="block text-small text-cream-muted mb-1.5">{{ $label }}</label>
    <div
        x-data="localSearchSelect({
            options: @js($countries),
            wireModel: @js($wireModel),
            initial: @js($value),
            placeholder: @js($placeholder),
        })"
        class="relative"
    >
        <button
            type="button"
            id="{{ $id }}"
            x-ref="trigger"
            @click="toggle()"
            @keydown.down.prevent="moveHighlight(1)"
            @keydown.up.prevent="moveHighlight(-1)"
            @keydown.enter.prevent="chooseHighlighted()"
            @keydown.escape.prevent="close()"
            @keydown.tab="close()"
            :aria-expanded="open.toString()"
            aria-haspopup="listbox"
            role="combobox"
            class="w-full flex items-center justify-between gap-2 rounded-lg border {{ $errors->has($wireModel) ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream text-right focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
        >
            <span x-text="selectedLabel || placeholder" :class="selectedLabel ? 'text-cream' : 'text-cream/50'"></span>
            <x-heroicon-o-chevron-up-down class="w-4 h-4 text-cream/50 shrink-0" aria-hidden="true" />
        </button>
        <div
            x-show="open"
            x-cloak
            @click.outside="close()"
            class="absolute z-20 mt-1 w-full rounded-lg border border-navy-border bg-navy-surface-2 shadow-elevated overflow-hidden"
        >
            <div class="p-2 border-b border-navy-border">
                <input
                    type="text"
                    x-ref="search"
                    x-model="query"
                    @input="onQueryInput()"
                    @keydown.down.prevent="moveHighlight(1)"
                    @keydown.up.prevent="moveHighlight(-1)"
                    @keydown.enter.prevent="chooseHighlighted()"
                    @keydown.escape.prevent="close()"
                    @keydown.tab="close()"
                    placeholder="{{ __('advertisements.traveler_country_search_placeholder') }}"
                    class="w-full rounded-md border border-navy-border bg-navy-surface px-2.5 py-1.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                >
            </div>
            <ul x-ref="menu" role="listbox" class="max-h-64 overflow-y-auto py-1">
                <template x-for="(option, index) in filtered" :key="option.value">
                    <li
                        @click="choose(option)"
                        @mouseenter="highlighted = index"
                        role="option"
                        :aria-selected="option.value === selected"
                        :class="index === highlighted ? 'bg-gold/20 text-gold' : 'text-cream hover:bg-navy-surface'"
                        class="px-3 py-2 text-small cursor-pointer"
                        x-text="option.label"
                    ></li>
                </template>
                <li x-show="filtered.length === 0" class="px-3 py-2 text-small text-cream/50">{{ __('advertisements.traveler_no_results') }}</li>
            </ul>
        </div>
    </div>
    @error($wireModel) <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
</div>
