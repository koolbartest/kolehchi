<div>
    <a href="{{ route('admin.interaction-disputes') }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
        &rarr; {{ __('admin.interaction_disputes_back_to_list') }}
    </a>

    <h1 class="text-xl font-bold mt-2 mb-4">{{ __('admin.interaction_disputes_detail_title') }} #{{ $interaction->id }}</h1>

    @if(session('interaction_dispute_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ __('admin.interaction_dispute_'.session('interaction_dispute_status')) }}
        </p>
    @endif

    @error('interaction_dispute')
        <p role="alert" class="text-red-600 text-sm mb-4">{{ $message }}</p>
    @enderror

    <div class="bg-white border rounded p-4 space-y-4">
        <div class="flex justify-between items-start gap-2">
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.interaction_disputes_col_advertisement') }}</p>
                <p class="font-bold">{{ $interaction->contactRequest?->advertisement?->title ?? __('interactions.advertisement_unavailable') }}</p>
            </div>
            <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100 whitespace-nowrap">{{ __('interactions.status_'.$interaction->status->value) }}</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.interaction_disputes_col_owner') }}</p>
                <p>{{ $interaction->owner?->name ?? __('interactions.unknown_user') }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.interaction_disputes_col_requester') }}</p>
                <p>{{ $interaction->requester?->name ?? __('interactions.unknown_user') }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.interaction_dispute_field_confirmation_state') }}</p>
                <p>
                    @if($interaction->hasOwnerConfirmed() && $interaction->hasRequesterConfirmed())
                        {{ __('admin.interaction_dispute_both_confirmed') }}
                    @elseif($interaction->hasOwnerConfirmed())
                        {{ __('admin.interaction_dispute_owner_confirmed_only') }}
                    @elseif($interaction->hasRequesterConfirmed())
                        {{ __('admin.interaction_dispute_requester_confirmed_only') }}
                    @else
                        {{ __('admin.interaction_dispute_neither_confirmed') }}
                    @endif
                </p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('interactions.disputed_at_label') }}</p>
                <p>{{ $interaction->disputed_at?->toDateString() }}</p>
            </div>
        </div>

        @if($interaction->dispute_reason)
            <div>
                <p class="text-gray-500 text-xs">{{ __('interactions.dispute_reason_label') }}</p>
                <p class="text-sm">{{ $interaction->dispute_reason }}</p>
            </div>
        @endif

        @if($interaction->resolved_at)
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm border-t pt-4">
                <div>
                    <p class="text-gray-500 text-xs">{{ __('admin.interaction_dispute_field_resolved_by') }}</p>
                    <p>{{ $interaction->resolvedBy?->name ?? __('interactions.unknown_user') }}</p>
                </div>
                <div>
                    <p class="text-gray-500 text-xs">{{ __('admin.interaction_dispute_field_resolved_at') }}</p>
                    <p>{{ $interaction->resolved_at->toDateString() }}</p>
                </div>
                <div class="sm:col-span-2">
                    <p class="text-gray-500 text-xs">{{ __('admin.interaction_dispute_field_resolution_reason') }}</p>
                    <p class="text-sm">{{ $interaction->resolution_reason }}</p>
                </div>
            </div>
        @endif

        @if($interaction->isDisputed())
            <div class="pt-3 border-t">
                <label for="dispute-resolution-reason" class="block text-sm font-medium mb-1">
                    {{ __('admin.interaction_dispute_resolution_reason_label') }}
                </label>
                <textarea
                    id="dispute-resolution-reason"
                    wire:model="resolutionReason"
                    rows="3"
                    class="border rounded p-2 w-full text-sm"
                    placeholder="{{ __('admin.interaction_dispute_resolution_reason_placeholder') }}"
                ></textarea>
                @error('resolutionReason') <p role="alert" class="text-brand-red text-xs mt-1">{{ $message }}</p> @enderror

                <div class="flex flex-wrap gap-2 items-center mt-3">
                    <button
                        type="button"
                        wire:click="resolveAsCompleted"
                        wire:loading.attr="disabled"
                        wire:target="resolveAsCompleted"
                        onclick="return confirm('{{ __('admin.interaction_dispute_confirm_resolve_completed') }}')"
                        class="min-h-11 bg-brand-red text-white rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="resolveAsCompleted">{{ __('admin.interaction_dispute_resolve_as_completed') }}</span>
                        <span wire:loading wire:target="resolveAsCompleted">...</span>
                    </button>
                    <button
                        type="button"
                        wire:click="resolveAsCancelled"
                        wire:loading.attr="disabled"
                        wire:target="resolveAsCancelled"
                        onclick="return confirm('{{ __('admin.interaction_dispute_confirm_resolve_cancelled') }}')"
                        class="min-h-11 border rounded px-3 py-2 text-brand-red text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="resolveAsCancelled">{{ __('admin.interaction_dispute_resolve_as_cancelled') }}</span>
                        <span wire:loading wire:target="resolveAsCancelled">...</span>
                    </button>
                </div>
            </div>
        @endif
    </div>
</div>
