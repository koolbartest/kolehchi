<div>
    <h1 class="text-xl font-bold mb-4">{{ __('contact_requests.sent_title') }}</h1>

    @if (session('contact_request_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ session('contact_request_status') }}
        </p>
    @endif

    @if (session('block_status'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ session('block_status') }}
        </p>
    @endif

    @error('contact_request')
        <p role="alert" class="text-red-600 text-sm mb-4">{{ $message }}</p>
    @enderror

    @error('block')
        <p role="alert" class="text-red-600 text-sm mb-4">{{ $message }}</p>
    @enderror

    @if($contactRequests->isEmpty())
        <x-empty-state icon="paper-airplane" :title="__('contact_requests.sent_empty')" />
    @else
        <div class="space-y-3">
            @foreach($contactRequests as $contactRequest)
                <div class="border rounded-lg p-4 bg-white" wire:key="sent-cr-{{ $contactRequest->id }}">
                    <div class="flex items-center justify-between mb-2 gap-2">
                        <span class="font-semibold">
                            {{ $contactRequest->advertisement?->title ?? __('contact_requests.advertisement_unavailable') }}
                        </span>
                        <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100">
                            {{ __('contact_requests.status_'.$contactRequest->status->value) }}
                        </span>
                    </div>

                    <p class="text-sm text-gray-700 mb-2">
                        {{ __('contact_requests.request_sent_to', ['name' => $contactRequest->owner?->name ?? __('contact_requests.unknown_user')]) }}
                    </p>

                    @if($contactRequest->isPending() && ! $contactRequest->isDueForExpiration())
                        <div class="flex items-center gap-3 text-sm">
                            <button
                                type="button"
                                wire:click="cancel({{ $contactRequest->id }})"
                                wire:loading.attr="disabled"
                                wire:target="cancel({{ $contactRequest->id }})"
                                class="min-h-11 border border-gray-300 rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                            >
                                <span wire:loading.remove wire:target="cancel({{ $contactRequest->id }})">{{ __('contact_requests.cancel_button') }}</span>
                                <span wire:loading wire:target="cancel({{ $contactRequest->id }})">...</span>
                            </button>
                        </div>
                    @endif

                    @if($contactRequest->isAccepted())
                        <div class="mt-3 pt-3 border-t text-sm">
                            @if(array_key_exists($contactRequest->id, $revealedContacts))
                                @php($contact = $revealedContacts[$contactRequest->id])
                                @if($contact['phone'] || $contact['telegram_username'])
                                    <p class="font-semibold mb-1">{{ __('contact_requests.contact_details_title') }}</p>
                                    @if($contact['phone'])
                                        <p>{{ __('contact_requests.contact_phone_label') }}: {{ $contact['phone'] }}</p>
                                    @endif
                                    @if($contact['telegram_username'])
                                        <p>{{ __('contact_requests.contact_telegram_label') }}: {{ '@'.$contact['telegram_username'] }}</p>
                                    @endif
                                @else
                                    <p class="text-gray-500">{{ __('contact_requests.no_contact_method_available') }}</p>
                                @endif
                            @else
                                <button
                                    type="button"
                                    wire:click="reveal({{ $contactRequest->id }})"
                                    wire:loading.attr="disabled"
                                    wire:target="reveal({{ $contactRequest->id }})"
                                    class="min-h-11 bg-brand-red text-white rounded p-2 px-4 disabled:opacity-50 disabled:cursor-not-allowed"
                                >
                                    <span wire:loading.remove wire:target="reveal({{ $contactRequest->id }})">{{ __('contact_requests.reveal_button') }}</span>
                                    <span wire:loading wire:target="reveal({{ $contactRequest->id }})">...</span>
                                </button>
                            @endif
                        </div>
                    @endif

                    <div class="mt-2 flex items-center gap-2 text-sm">
                        @if(in_array($contactRequest->owner_id, $blockedUserIds))
                            <span class="text-xs text-gray-500">{{ __('blocks.blocked_status_label') }}</span>
                            <button
                                type="button"
                                wire:click="unblockUser({{ $contactRequest->owner_id }})"
                                wire:loading.attr="disabled"
                                wire:target="unblockUser({{ $contactRequest->owner_id }})"
                                class="border border-gray-300 rounded p-2 px-3 text-xs disabled:opacity-50"
                            >
                                {{ __('blocks.unblock_button') }}
                            </button>
                        @else
                            <button
                                type="button"
                                wire:click="blockUser({{ $contactRequest->owner_id }})"
                                wire:confirm="{{ __('blocks.confirm_message') }}"
                                wire:loading.attr="disabled"
                                wire:target="blockUser({{ $contactRequest->owner_id }})"
                                class="border border-gray-300 rounded p-2 px-3 text-xs disabled:opacity-50"
                            >
                                {{ __('blocks.block_button') }}
                            </button>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mt-4">{{ $contactRequests->links() }}</div>
    @endif
</div>
