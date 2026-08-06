<div>
    <h1 class="text-xl font-bold mb-4">{{ __('interactions.page_title') }}</h1>

    @if (session('interaction_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ session('interaction_status') }}
        </p>
    @endif

    @error('interaction')
        <p role="alert" class="text-red-600 text-sm mb-4">{{ $message }}</p>
    @enderror

    @error('review')
        <p role="alert" class="text-red-600 text-sm mb-4">{{ $message }}</p>
    @enderror

    @if($interactions->isEmpty())
        <x-empty-state icon="chat-bubble-left-right" :title="__('interactions.empty')" />
    @else
        <div class="space-y-3">
            @foreach($interactions as $interaction)
                @php
                    $isOwner = $interaction->owner_id === auth()->id();
                    $counterparty = $isOwner ? $interaction->requester : $interaction->owner;
                    $ownConfirmedAt = $isOwner ? $interaction->owner_confirmed_at : $interaction->requester_confirmed_at;
                    $otherConfirmedAt = $isOwner ? $interaction->requester_confirmed_at : $interaction->owner_confirmed_at;
                    $anyConfirmation = $interaction->hasOwnerConfirmed() || $interaction->hasRequesterConfirmed();
                @endphp
                <div class="border rounded-lg p-4 bg-white" wire:key="interaction-{{ $interaction->id }}">
                    <div class="flex items-center justify-between mb-2 gap-2">
                        <span class="font-semibold">
                            {{ $interaction->contactRequest?->advertisement?->title ?? __('interactions.advertisement_unavailable') }}
                        </span>
                        <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100">
                            {{ __('interactions.status_'.$interaction->status->value) }}
                        </span>
                    </div>

                    <p class="text-sm text-gray-700 mb-1">
                        {{ __('interactions.role_'.($isOwner ? 'owner' : 'requester')) }}
                    </p>
                    <p class="text-sm text-gray-700 mb-2">
                        {{ __('interactions.counterparty_label', ['name' => $counterparty?->name ?? __('interactions.unknown_user')]) }}
                    </p>

                    <div class="text-xs text-gray-500 space-y-1 mb-3">
                        <p>{{ __('interactions.created_at_label') }}: {{ $interaction->created_at->format('Y-m-d') }}</p>
                        @if($ownConfirmedAt)
                            <p>{{ __('interactions.own_confirmed_at_label') }}: {{ $ownConfirmedAt->format('Y-m-d') }}</p>
                        @endif
                        @if($otherConfirmedAt)
                            <p>{{ __('interactions.other_confirmed_at_label') }}: {{ $otherConfirmedAt->format('Y-m-d') }}</p>
                        @endif
                        @if($interaction->completed_at)
                            <p>{{ __('interactions.completed_at_label') }}: {{ $interaction->completed_at->format('Y-m-d') }}</p>
                        @endif
                        @if($interaction->disputed_at)
                            <p>{{ __('interactions.disputed_at_label') }}: {{ $interaction->disputed_at->format('Y-m-d') }}</p>
                        @endif
                        @if($interaction->cancelled_at)
                            <p>{{ __('interactions.cancelled_at_label') }}: {{ $interaction->cancelled_at->format('Y-m-d') }}</p>
                        @endif
                    </div>

                    @if($interaction->isDisputed() && $interaction->dispute_reason)
                        <p class="text-xs text-red-600 mt-2 mb-2">
                            <span class="font-semibold">{{ __('interactions.dispute_reason_label') }}:</span>
                            {{ $interaction->dispute_reason }}
                        </p>
                    @endif

                    <div class="mb-2">
                        <button type="button" wire:click="toggleReportForm({{ $interaction->id }})" class="text-xs text-gray-600 underline">
                            {{ __('reports.report_interaction_button') }}
                        </button>
                    </div>

                    @if($reportingInteractionId === $interaction->id)
                        @include('livewire.partials.report-form', [
                            'categoryModel' => 'reportCategories.'.$interaction->id,
                            'explanationModel' => 'reportExplanations.'.$interaction->id,
                            'submitAction' => 'reportInteraction('.$interaction->id.')',
                            'cancelAction' => 'toggleReportForm('.$interaction->id.')',
                            'errorKey' => 'report',
                            'idSuffix' => 'interaction-'.$interaction->id,
                        ])
                    @endif

                    @if($interaction->isActive())
                        <div class="flex flex-wrap items-center gap-3 text-sm">
                            <button
                                type="button"
                                wire:click="confirm({{ $interaction->id }})"
                                wire:loading.attr="disabled"
                                wire:target="confirm({{ $interaction->id }})"
                                class="min-h-11 bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <span wire:loading.remove wire:target="confirm({{ $interaction->id }})">{{ __('interactions.confirm_button') }}</span>
                                <span wire:loading wire:target="confirm({{ $interaction->id }})">...</span>
                            </button>

                            @if(! $anyConfirmation)
                                <button
                                    type="button"
                                    wire:click="cancel({{ $interaction->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="cancel({{ $interaction->id }})"
                                    class="min-h-11 border border-gray-300 rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    <span wire:loading.remove wire:target="cancel({{ $interaction->id }})">{{ __('interactions.cancel_button') }}</span>
                                    <span wire:loading wire:target="cancel({{ $interaction->id }})">...</span>
                                </button>
                            @endif

                            @if($anyConfirmation)
                                <button
                                    type="button"
                                    wire:click="toggleDisputeForm({{ $interaction->id }})"
                                    class="min-h-11 border border-gray-300 rounded p-2 px-4"
                                >
                                    {{ __('interactions.dispute_open_button') }}
                                </button>
                            @endif
                        </div>

                        @if($anyConfirmation && $disputingInteractionId === $interaction->id)
                            <div class="mt-3 pt-3 border-t">
                                <label for="dispute-reason-{{ $interaction->id }}" class="block text-sm font-medium mb-1">
                                    {{ __('interactions.dispute_reason_input_label') }}
                                </label>
                                <textarea
                                    id="dispute-reason-{{ $interaction->id }}"
                                    wire:model="disputeReasons.{{ $interaction->id }}"
                                    rows="3"
                                    class="border rounded p-2 w-full text-sm"
                                    placeholder="{{ __('interactions.dispute_reason_placeholder') }}"
                                ></textarea>
                                <div class="flex items-center gap-3 mt-2 text-sm">
                                    <button
                                        type="button"
                                        wire:click="dispute({{ $interaction->id }})"
                                        wire:loading.attr="disabled"
                                        wire:target="dispute({{ $interaction->id }})"
                                        class="min-h-11 bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                                    >
                                        <span wire:loading.remove wire:target="dispute({{ $interaction->id }})">{{ __('interactions.dispute_submit_button') }}</span>
                                        <span wire:loading wire:target="dispute({{ $interaction->id }})">...</span>
                                    </button>
                                    <button
                                        type="button"
                                        wire:click="toggleDisputeForm({{ $interaction->id }})"
                                        class="min-h-11 border border-gray-300 rounded p-2 px-4"
                                    >
                                        {{ __('interactions.dispute_form_cancel_button') }}
                                    </button>
                                </div>
                            </div>
                        @endif
                    @endif

                    @if($interaction->isCompleted())
                        @php($myReview = $interaction->reviews->first())

                        @if($myReview)
                            <div class="mt-3 pt-3 border-t text-sm" wire:key="review-summary-{{ $interaction->id }}">
                                <p class="text-gray-500 text-xs mb-1">{{ __('reviews.your_review_label') }}</p>
                                <p class="font-semibold">{{ __('reviews.rating_summary', ['rating' => $myReview->rating]) }}</p>
                                @if($myReview->body)
                                    <p class="text-sm text-gray-700 mt-1 whitespace-pre-line">{{ $myReview->body }}</p>
                                @endif
                                <p class="text-xs text-gray-500 mt-1">{{ __('reviews.submitted_at_label') }}: {{ $myReview->created_at->format('Y-m-d') }}</p>
                            </div>
                        @else
                            <div class="mt-3 pt-3 border-t">
                                <button type="button" wire:click="toggleReviewForm({{ $interaction->id }})" class="text-xs text-gray-600 underline">
                                    {{ __('reviews.open_button') }}
                                </button>

                                @if($reviewingInteractionId === $interaction->id)
                                    <div class="mt-3 space-y-2" wire:key="review-form-{{ $interaction->id }}">
                                        <div>
                                            <label for="review-rating-{{ $interaction->id }}" class="block text-sm font-medium mb-1">
                                                {{ __('reviews.rating_label') }}
                                            </label>
                                            <select
                                                id="review-rating-{{ $interaction->id }}"
                                                wire:model="reviewRatings.{{ $interaction->id }}"
                                                class="border rounded p-2 w-full sm:w-auto text-sm"
                                            >
                                                <option value="">{{ __('reviews.rating_placeholder') }}</option>
                                                @for($i = 1; $i <= 5; $i++)
                                                    <option value="{{ $i }}">{{ $i }}</option>
                                                @endfor
                                            </select>
                                        </div>

                                        <div>
                                            <label for="review-body-{{ $interaction->id }}" class="block text-sm font-medium mb-1">
                                                {{ __('reviews.body_label') }}
                                            </label>
                                            <textarea
                                                id="review-body-{{ $interaction->id }}"
                                                wire:model="reviewBodies.{{ $interaction->id }}"
                                                rows="3"
                                                maxlength="2000"
                                                class="border rounded p-2 w-full text-sm"
                                                placeholder="{{ __('reviews.body_placeholder') }}"
                                            ></textarea>
                                        </div>

                                        <div class="flex items-center gap-3 text-sm">
                                            <button
                                                type="button"
                                                wire:click="submitReview({{ $interaction->id }})"
                                                wire:loading.attr="disabled"
                                                wire:target="submitReview({{ $interaction->id }})"
                                                class="min-h-11 bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                                            >
                                                <span wire:loading.remove wire:target="submitReview({{ $interaction->id }})">{{ __('reviews.submit_button') }}</span>
                                                <span wire:loading wire:target="submitReview({{ $interaction->id }})">...</span>
                                            </button>
                                            <button
                                                type="button"
                                                wire:click="toggleReviewForm({{ $interaction->id }})"
                                                class="min-h-11 border border-gray-300 rounded p-2 px-4 text-sm"
                                            >
                                                {{ __('reviews.cancel_button') }}
                                            </button>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        @endif

                        @php($receivedReview = $interaction->receivedReviews->first())

                        @if($receivedReview)
                            <div class="mt-3 pt-3 border-t text-sm" wire:key="received-review-{{ $interaction->id }}">
                                <p class="text-gray-500 text-xs mb-1">{{ __('reviews.review_about_you_label') }}</p>
                                <p class="font-semibold">{{ __('reviews.rating_summary', ['rating' => $receivedReview->rating]) }}</p>
                                @if($receivedReview->body)
                                    <p class="text-sm text-gray-700 mt-1 whitespace-pre-line">{{ $receivedReview->body }}</p>
                                @endif
                                <p class="text-xs text-gray-500 mt-1">{{ __('reviews.submitted_at_label') }}: {{ $receivedReview->created_at->format('Y-m-d') }}</p>

                                <div class="mt-2">
                                    <button type="button" wire:click="toggleReviewReportForm({{ $receivedReview->id }})" class="text-xs text-gray-600 underline">
                                        {{ __('reports.report_review_button') }}
                                    </button>
                                </div>

                                @if($reportingReviewId === $receivedReview->id)
                                    @include('livewire.partials.report-form', [
                                        'categoryModel' => 'reviewReportCategories.'.$receivedReview->id,
                                        'explanationModel' => 'reviewReportExplanations.'.$receivedReview->id,
                                        'submitAction' => 'reportReview('.$receivedReview->id.')',
                                        'cancelAction' => 'toggleReviewReportForm('.$receivedReview->id.')',
                                        'errorKey' => 'review_report',
                                        'idSuffix' => 'review-'.$receivedReview->id,
                                    ])
                                @endif
                            </div>
                        @endif
                    @endif
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $interactions->links() }}</div>
    @endif
</div>
