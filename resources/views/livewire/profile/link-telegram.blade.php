<div class="bg-white border rounded-lg p-6 max-w-xl">
    <h1 class="text-lg font-bold mb-4">{{ __('telegram.link_page_title') }}</h1>

    @if (! $botConfigured)
        <p class="text-sm text-gray-500">{{ __('telegram.link_unavailable') }}</p>
    @else
        <p class="text-sm text-gray-600 mb-4">{{ __('telegram.link_instructions') }}</p>

        <button
            type="button"
            wire:click="generate"
            wire:loading.attr="disabled"
            wire:target="generate"
            class="min-h-11 border rounded px-4 py-2 text-sm font-semibold disabled:opacity-50 disabled:cursor-not-allowed"
        >
            <span wire:loading.remove wire:target="generate">{{ __('telegram.link_button') }}</span>
            <span wire:loading wire:target="generate">...</span>
        </button>

        @if ($linkUrl)
            <div class="mt-4 p-3 border rounded bg-gray-50">
                <a href="{{ $linkUrl }}" target="_blank" rel="noopener" class="text-sm break-all underline">{{ $linkUrl }}</a>
                <p class="text-xs text-gray-500 mt-2">{{ __('telegram.link_expires_note') }}</p>
            </div>
        @endif
    @endif
</div>
