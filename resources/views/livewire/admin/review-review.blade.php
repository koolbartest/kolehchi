{{--
    Phase 15C — Review Staff Moderation detail/review page. Renders the
    Review's own safe fields (rating/body/status/timestamps) plus a
    type-safe Interaction summary (status + participant names only — never
    phone/Telegram, mirroring App\Http\Livewire\Admin\ReportReview's own
    Interaction-target rendering) and, once hidden, the moderation
    attribution (hidden by/at/reason — staff-only, never shown to a
    participant since this entire page is reviewer-only).
--}}
<div>
    <a href="{{ route('admin.reviews') }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
        &rarr; {{ __('admin.reviews_back_to_list') }}
    </a>

    <h1 class="text-xl font-bold mt-2 mb-4">{{ __('admin.reviews_detail_title') }} #{{ $review->id }}</h1>

    @if(session('review_moderation_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ __('admin.reviews_'.session('review_moderation_status').'_success') }}
        </p>
    @endif

    @error('review_moderation')
        <p role="alert" class="text-red-600 text-sm mb-4">{{ $message }}</p>
    @enderror

    <div class="bg-white border rounded p-4 space-y-4">
        <div class="flex justify-between items-start gap-2">
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reviews_field_rating') }}</p>
                <p class="font-bold">{{ $review->rating }}/5</p>
            </div>
            <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100 whitespace-nowrap">{{ __('admin.reviews_status_'.$review->status->value) }}</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reviews_field_reviewer') }}</p>
                <p>{{ $review->reviewer?->name ?? __('interactions.unknown_user') }}</p>
            </div>
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reviews_field_reviewee') }}</p>
                <p>{{ $review->reviewee?->name ?? __('interactions.unknown_user') }}</p>
            </div>
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reviews_field_created_at') }}</p>
                <p>{{ $review->created_at->toDateString() }}</p>
            </div>
        </div>

        @if($review->body)
            <div>
                <p class="text-gray-500 text-xs">{{ __('admin.reviews_field_body') }}</p>
                <p class="text-sm whitespace-pre-line">{{ $review->body }}</p>
            </div>
        @endif

        <div class="border-t pt-4">
            <p class="text-gray-500 text-xs mb-2">{{ __('admin.reviews_field_interaction') }}</p>

            @if($review->interaction)
                <p class="text-sm font-semibold">#{{ $review->interaction->id }}</p>
                <p class="text-xs text-gray-600">{{ __('interactions.status_'.$review->interaction->status->value) }}</p>
                <p class="text-xs text-gray-600 mt-1">
                    {{ __('admin.interaction_disputes_col_owner') }}: {{ $review->interaction->owner?->name ?? __('interactions.unknown_user') }}
                </p>
                <p class="text-xs text-gray-600">
                    {{ __('admin.interaction_disputes_col_requester') }}: {{ $review->interaction->requester?->name ?? __('interactions.unknown_user') }}
                </p>
            @else
                <p class="text-sm text-gray-500">{{ __('admin.reviews_interaction_missing') }}</p>
            @endif
        </div>

        @if($review->isHidden())
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm border-t pt-4">
                <div>
                    <p class="text-gray-500 text-xs">{{ __('admin.reviews_field_hidden_by') }}</p>
                    <p>{{ $review->hiddenBy?->name ?? __('interactions.unknown_user') }}</p>
                </div>
                <div>
                    <p class="text-gray-500 text-xs">{{ __('admin.reviews_field_hidden_at') }}</p>
                    <p>{{ $review->hidden_at?->toDateString() }}</p>
                </div>
                @if($review->hidden_reason)
                    <div class="sm:col-span-2">
                        <p class="text-gray-500 text-xs">{{ __('admin.reviews_field_hidden_reason') }}</p>
                        <p class="text-sm whitespace-pre-line">{{ $review->hidden_reason }}</p>
                    </div>
                @endif
            </div>
        @endif

        <div class="pt-3 border-t">
            @if($review->isVisible())
                <label for="review-hidden-reason" class="block text-sm font-medium mb-1">
                    {{ __('admin.reviews_hidden_reason_label') }}
                </label>
                <textarea
                    id="review-hidden-reason"
                    wire:model="hiddenReason"
                    rows="3"
                    maxlength="1000"
                    class="border rounded p-2 w-full text-sm"
                    placeholder="{{ __('admin.reviews_hidden_reason_placeholder') }}"
                ></textarea>
                @error('hiddenReason') <p role="alert" class="text-brand-red text-xs mt-1">{{ $message }}</p> @enderror

                <div class="flex flex-wrap gap-2 items-center mt-3">
                    <button
                        type="button"
                        wire:click="hide"
                        wire:loading.attr="disabled"
                        wire:target="hide"
                        onclick="return confirm('{{ __('admin.reviews_confirm_hide') }}')"
                        class="min-h-11 bg-brand-red text-white rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="hide">{{ __('admin.reviews_hide') }}</span>
                        <span wire:loading wire:target="hide">...</span>
                    </button>
                </div>
            @elseif($review->isHidden())
                <div class="flex flex-wrap gap-2 items-center">
                    <button
                        type="button"
                        wire:click="restore"
                        wire:loading.attr="disabled"
                        wire:target="restore"
                        onclick="return confirm('{{ __('admin.reviews_confirm_restore') }}')"
                        class="min-h-11 border rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="restore">{{ __('admin.reviews_restore') }}</span>
                        <span wire:loading wire:target="restore">...</span>
                    </button>
                </div>
            @endif
        </div>
    </div>
</div>
