<div x-data="{ rejecting: false }">
    <a href="{{ route('admin.traveler-verifications') }}" class="inline-flex items-center min-h-11 text-brand-red text-sm">
        &rarr; {{ __('admin.traveler_verifications_back_to_list') }}
    </a>

    <h1 class="text-xl font-bold mt-2 mb-4">{{ __('admin.traveler_verifications_detail_title') }}</h1>

    @if(session('traveler_verification_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ __('admin.verification_action_'.session('traveler_verification_status')) }}
        </p>
    @endif

    <div class="bg-white border rounded p-4 space-y-4">
        <div class="flex justify-between items-start gap-2">
            <div>
                <p class="font-bold">{{ $verification->user?->name ?? __('traveler_verifications.unknown_owner') }}</p>
                <p class="text-xs text-gray-600 break-all">{{ $verification->user?->email }}</p>
            </div>
            <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100 whitespace-nowrap">{{ __('traveler_verifications.status_'.$verification->status) }}</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-sm">
            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_advertisement') }}</p>
                @if($verification->advertisement)
                    <p>{{ $verification->advertisement->title }}</p>
                @else
                    <p class="text-gray-500">{{ __('traveler_verifications.field_no_advertisement') }}</p>
                @endif
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_flight_date') }}</p>
                <p>{{ $verification->flight_date?->toDateString() }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('advertisements.field_origin_country') }} / {{ __('advertisements.field_origin_city') }}</p>
                <p>{{ $verification->origin_country ?? '—' }} / {{ $verification->origin_city ?? '—' }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('advertisements.field_destination_country') }} / {{ __('advertisements.field_destination_city') }}</p>
                <p>{{ $verification->destination_country ?? '—' }} / {{ $verification->destination_city ?? '—' }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_contact_phone') }}</p>
                <p>{{ $verification->contact_phone ?? '—' }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_created_at') }}</p>
                <p>{{ $verification->created_at?->toJSON() }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_reviewer') }}</p>
                <p>{{ $verification->reviewedBy?->name ?? __('traveler_verifications.field_no_reviewer') }}</p>
            </div>

            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_reviewed_at') }}</p>
                <p>{{ $verification->reviewed_at?->toJSON() ?? __('traveler_verifications.field_no_reviewer') }}</p>
            </div>

            @if($verification->isApproved())
                <div>
                    <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_due_for_expiration_from') }}</p>
                    <p class="text-amber-600">{{ $verification->flight_date->copy()->addDays(2)->toDateString() }}</p>
                </div>
            @endif
        </div>

        @if($verification->notes)
            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_notes') }}</p>
                <p class="text-sm">{{ $verification->notes }}</p>
            </div>
        @endif

        @if($verification->rejection_reason)
            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_rejection_reason') }}</p>
                <p class="text-sm text-red-600">{{ $verification->rejection_reason }}</p>
            </div>
        @endif

        <div class="flex flex-wrap gap-2 items-start pt-3 border-t">
            @can('approve', $verification)
                @if($verification->isPending())
                    <button
                        type="button"
                        wire:click="approve"
                        wire:loading.attr="disabled"
                        wire:target="approve"
                        onclick="return confirm('{{ __('admin.confirm_approve_verification') }}')"
                        class="min-h-11 bg-brand-red text-white rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="approve">{{ __('admin.approve') }}</span>
                        <span wire:loading wire:target="approve">...</span>
                    </button>
                @endif
            @endcan

            @can('reject', $verification)
                @if($verification->isPending())
                    <div class="flex flex-col gap-1">
                        <button
                            type="button"
                            @click="rejecting = !rejecting"
                            class="min-h-11 border rounded px-3 py-2 text-brand-red text-sm self-start"
                            :aria-expanded="rejecting.toString()"
                            aria-controls="tv-review-reject-panel"
                        >
                            {{ __('admin.reject') }}
                        </button>
                        <div id="tv-review-reject-panel" x-show="rejecting" x-cloak class="flex items-start gap-2">
                            <div class="flex-1">
                                <label for="tv-review-reject-reason" class="sr-only">{{ __('admin.reject_reason_label') }}</label>
                                <textarea
                                    id="tv-review-reject-reason"
                                    wire:model="rejectReason"
                                    class="border rounded p-2 w-full text-sm"
                                    rows="2"
                                    placeholder="{{ __('admin.verification_reject_reason_placeholder') }}"
                                ></textarea>
                                @error('rejectReason') <p role="alert" class="text-brand-red text-xs mt-1">{{ $message }}</p> @enderror
                            </div>
                            <button
                                type="button"
                                wire:click="reject"
                                wire:loading.attr="disabled"
                                wire:target="reject"
                                onclick="return confirm('{{ __('admin.confirm_reject_verification') }}')"
                                class="inline-flex items-center min-h-11 text-brand-red text-xs border rounded px-2 py-1 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                {{ __('admin.submit_reject') }}
                            </button>
                        </div>
                    </div>
                @endif
            @endcan

            @can('expire', $verification)
                @if($verification->isApproved())
                    <button
                        type="button"
                        wire:click="expire"
                        wire:loading.attr="disabled"
                        wire:target="expire"
                        onclick="return confirm('{{ __('admin.confirm_expire_verification') }}')"
                        class="min-h-11 text-gray-700 border rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="expire">{{ __('admin.expire') }}</span>
                        <span wire:loading wire:target="expire">...</span>
                    </button>
                @endif
            @endcan

            @can('cancel', $verification)
                @if($verification->isPending() || $verification->isApproved())
                    <button
                        type="button"
                        wire:click="cancel"
                        wire:loading.attr="disabled"
                        wire:target="cancel"
                        onclick="return confirm('{{ __('admin.confirm_cancel_verification') }}')"
                        class="min-h-11 text-gray-700 border rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="cancel">{{ __('admin.cancel') }}</span>
                        <span wire:loading wire:target="cancel">...</span>
                    </button>
                @endif
            @endcan

            @php
                $hasAnyAction = auth()->user()->can('approve', $verification)
                    || auth()->user()->can('reject', $verification)
                    || auth()->user()->can('expire', $verification)
                    || auth()->user()->can('cancel', $verification);
            @endphp
            @if(! $hasAnyAction)
                <span class="text-xs text-gray-500">{{ __('admin.no_actions_available') }}</span>
            @endif
        </div>
    </div>
</div>
