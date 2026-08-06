{{--
    Phase 18D — mirrors partials/advertisement-moderation-actions.blade.php's
    exact pattern: $commercialAdvertisement is passed explicitly from the
    parent view (not resolved via $this inside this partial). Each button
    only renders when both the real Policy (@can) and the row's current
    status (@if isActive()/isPaused()) allow it — the second condition is
    UX only (hiding a button that would certainly fail in the Service), not
    an independent security boundary; CommercialAdvertisementService
    re-checks every transition independently.
--}}
<div class="flex flex-wrap gap-2 items-start">
    @can('pause', $commercialAdvertisement)
        @if($commercialAdvertisement->isActive())
            <button
                type="button"
                wire:click="pause({{ $commercialAdvertisement->id }})"
                wire:loading.attr="disabled"
                wire:target="pause({{ $commercialAdvertisement->id }})"
                onclick="return confirm('{{ __('admin.commercial_advertisements_confirm_pause') }}')"
                class="inline-flex items-center min-h-11 text-yellow-700 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="pause({{ $commercialAdvertisement->id }})">{{ __('admin.commercial_advertisements_pause') }}</span>
                <span wire:loading wire:target="pause({{ $commercialAdvertisement->id }})">...</span>
            </button>
        @endif
    @endcan

    @can('resume', $commercialAdvertisement)
        @if($commercialAdvertisement->isPaused())
            <button
                type="button"
                wire:click="resume({{ $commercialAdvertisement->id }})"
                wire:loading.attr="disabled"
                wire:target="resume({{ $commercialAdvertisement->id }})"
                onclick="return confirm('{{ __('admin.commercial_advertisements_confirm_resume') }}')"
                class="inline-flex items-center min-h-11 text-green-700 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="resume({{ $commercialAdvertisement->id }})">{{ __('admin.commercial_advertisements_resume') }}</span>
                <span wire:loading wire:target="resume({{ $commercialAdvertisement->id }})">...</span>
            </button>
        @endif
    @endcan
</div>
