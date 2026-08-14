{{--
    انتخاب‌گر جست‌وجوپذیر فشردهٔ شهر — مشترک بین Traveler/Companion (Cargo
    اصلاً شهر ندارد). برخلاف کشور، فهرست همیشه از سرور و Scoped به کشور
    انتخاب‌شده می‌آید (رجوع به originCities()/destinationCities() در
    Create.php) — هرگز کل دیتاست شهرها یک‌جا. $wireKey باید شامل مقدار
    کشور انتخاب‌شده باشد (مثلاً "origin-city-select-{{ $origin_country }}")
    تا با تغییر کشور، Livewire این گره را کاملاً از نو بسازد و مقدار
    نمایشی قبلی هم پاک شود.
--}}
@props([
    'id',
    'wireModel',
    'queryWireModel',
    'value' => '',
    'label',
    'cities',
    'disabled' => false,
    'placeholder',
    'searchPlaceholder',
    'wireKey',
])

<div>
    <label for="{{ $id }}" class="block text-small text-cream-muted mb-1.5">{{ $label }}</label>
    <div
        wire:key="{{ $wireKey }}"
        x-data="serverSearchSelect({
            wireModel: @js($wireModel),
            queryWireModel: @js($queryWireModel),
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
            @if($disabled) disabled @endif
            :aria-expanded="open.toString()"
            aria-haspopup="listbox"
            role="combobox"
            class="w-full flex items-center justify-between gap-2 rounded-lg border {{ $errors->has($wireModel) ? 'border-danger' : 'border-navy-border' }} bg-navy-surface-2 px-3 py-2.5 text-body text-cream text-right focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
        >
            <span x-text="selected || placeholder" :class="selected ? 'text-cream' : 'text-cream/50'"></span>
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
                    wire:model.live.debounce.300ms="{{ $queryWireModel }}"
                    @keydown.down.prevent="moveHighlight(1)"
                    @keydown.up.prevent="moveHighlight(-1)"
                    @keydown.enter.prevent="chooseHighlighted()"
                    @keydown.escape.prevent="close()"
                    placeholder="{{ $searchPlaceholder }}"
                    class="w-full rounded-md border border-navy-border bg-navy-surface px-2.5 py-1.5 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                >
            </div>
            <ul x-ref="menu" role="listbox" class="max-h-64 overflow-y-auto py-1">
                @forelse($cities as $city)
                    <li
                        wire:key="{{ $wireKey }}-opt-{{ $city->id }}"
                        data-option="{{ $city->name }}"
                        @click="choose('{{ $city->name }}')"
                        role="option"
                        class="px-3 py-2 text-small text-cream cursor-pointer hover:bg-navy-surface"
                    >{{ $city->name }}</li>
                @empty
                    <li class="px-3 py-2 text-small text-cream/50">{{ __('advertisements.traveler_no_results') }}</li>
                @endforelse
            </ul>
        </div>
    </div>
    @error($wireModel) <p role="alert" class="mt-1.5 text-caption text-danger">{{ $message }}</p> @enderror
</div>
