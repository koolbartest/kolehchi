{{--
    Phase 15B-B1 — reusable Report submission form. Shared markup for all
    three report targets (Advertisement, Interaction, User) so the
    category-select/explanation-textarea pair is never duplicated across the
    three Livewire views that use it. The parent component owns all real
    state and every wire:model/wire:click target is passed in as a plain
    string, so this partial has no logic of its own — every enum value/
    error message still comes from App\Enums\ReportCategory and lang/*/reports.php.

    Expects: $categoryModel, $explanationModel, $submitAction, $cancelAction,
    $errorKey, $idSuffix (all strings).
--}}
<div class="mt-3 pt-3 border-t space-y-2" wire:key="report-form-{{ $idSuffix }}">
    <div>
        <label for="report-category-{{ $idSuffix }}" class="block text-sm font-medium mb-1">
            {{ __('reports.category_label') }}
        </label>
        <select
            id="report-category-{{ $idSuffix }}"
            wire:model="{{ $categoryModel }}"
            class="border rounded p-2 w-full text-sm"
        >
            <option value="">{{ __('reports.category_placeholder') }}</option>
            @foreach(\App\Enums\ReportCategory::cases() as $case)
                <option value="{{ $case->value }}">{{ __('reports.category_'.$case->value) }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="report-explanation-{{ $idSuffix }}" class="block text-sm font-medium mb-1">
            {{ __('reports.explanation_label') }}
        </label>
        <textarea
            id="report-explanation-{{ $idSuffix }}"
            wire:model="{{ $explanationModel }}"
            rows="3"
            maxlength="2000"
            class="border rounded p-2 w-full text-sm"
            placeholder="{{ __('reports.explanation_placeholder') }}"
        ></textarea>
    </div>

    @error($errorKey)
        <p role="alert" class="text-red-600 text-sm">{{ $message }}</p>
    @enderror

    <div class="flex items-center gap-3 text-sm">
        <button
            type="button"
            wire:click="{{ $submitAction }}"
            wire:loading.attr="disabled"
            wire:target="{{ $submitAction }}"
            class="min-h-11 bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
        >
            <span wire:loading.remove wire:target="{{ $submitAction }}">{{ __('reports.submit_button') }}</span>
            <span wire:loading wire:target="{{ $submitAction }}">...</span>
        </button>
        <button
            type="button"
            wire:click="{{ $cancelAction }}"
            class="min-h-11 border border-gray-300 rounded p-2 px-4 text-sm"
        >
            {{ __('reports.cancel_button') }}
        </button>
    </div>
</div>
