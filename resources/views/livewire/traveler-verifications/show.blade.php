<div>
    <a href="{{ route('traveler-verifications.mine') }}" class="text-brand-red text-sm">
        &rarr; {{ __('traveler_verifications.back_to_list') }}
    </a>

    <h1 class="text-xl font-bold mt-2 mb-4">{{ __('traveler_verifications.detail_title') }}</h1>

    @if(session('traveler_verification_cancelled'))
        <p class="text-green-700 bg-green-50 border border-green-200 rounded p-3 mb-4">
            {{ __('traveler_verifications.cancel_success') }}
        </p>
    @endif

    <div class="bg-white border rounded p-4 space-y-4">
        <div class="flex justify-between items-start gap-2">
            <span class="text-xs font-semibold px-2 py-1 rounded bg-gray-100 whitespace-nowrap">
                {{ __('traveler_verifications.status_'.$verification->status) }}
            </span>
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
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_created_at') }}</p>
                <p>{{ $verification->created_at?->toDateString() }}</p>
            </div>

            @if($verification->reviewed_at)
                <div>
                    <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_reviewed_at') }}</p>
                    <p>{{ $verification->reviewed_at->toDateString() }}</p>
                </div>
            @endif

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

        @if($verification->isRejected() && $verification->rejection_reason)
            <div>
                <p class="text-gray-500 text-xs">{{ __('traveler_verifications.field_rejection_reason') }}</p>
                <p class="text-sm text-red-600">{{ $verification->rejection_reason }}</p>
            </div>
        @endif

        @if($verification->isPending())
            <div class="pt-3 border-t">
                <button
                    type="button"
                    wire:click="cancel"
                    wire:loading.attr="disabled"
                    wire:target="cancel"
                    onclick="return confirm('{{ __('traveler_verifications.confirm_cancel') }}')"
                    class="min-h-11 text-gray-700 border rounded px-3 py-2 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
                >
                    <span wire:loading.remove wire:target="cancel">{{ __('traveler_verifications.cancel_button') }}</span>
                    <span wire:loading wire:target="cancel">...</span>
                </button>
            </div>
        @endif
    </div>

    {{-- Kolehchi traveler-review — "مدارک سفر". دقیقاً همان سیستم بصری
         تیره/طلایی صفحات بازطراحی‌شدهٔ Admin (bg-navy-surface/text-cream/
         text-gold) — این کارت جدید، مستقل از کارت سفید بالا، بدون
         بازطراحی آن کارت. --}}
    @if($verification->document_status)
        <div class="bg-navy-surface border border-navy-border rounded-2xl shadow-elevated p-5 md:p-6 space-y-5 mt-6">
            <h2 class="text-h3 font-bold text-cream">{{ __('traveler_verifications.documents_title') }}</h2>

            @if(session('traveler_document_uploaded'))
                <div role="status" class="flex items-center gap-2 rounded-lg bg-navy-surface-2 border border-gold/30 text-gold px-4 py-3 text-small font-medium">
                    {{ __('traveler_verifications.document_upload_success') }}
                </div>
            @endif

            <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap bg-navy-surface-2 border border-gold/30 text-gold">
                {{ __('traveler_verifications.document_status_'.$verification->document_status) }}
            </span>

            @if($verification->document_admin_message)
                <div class="rounded-xl border border-gold/30 bg-navy-surface-2 p-4">
                    <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('traveler_verifications.documents_admin_message') }}</p>
                    <p class="text-small text-cream">{{ $verification->document_admin_message }}</p>
                </div>
            @endif

            @php($requestedTypes = $verification->document_types_requested ?? [])
            @php($uploadedTypes = $verification->documents->pluck('document_type')->all())

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                @foreach($this->documentTypes() as $type)
                    @php($present = in_array($type, $uploadedTypes, true))
                    @php($needsResubmission = in_array($type, $requestedTypes, true))
                    <div class="rounded-xl border p-4 {{ $needsResubmission ? 'border-danger/40 bg-navy-surface-2' : ($present ? 'border-gold/30 bg-navy-surface-2' : 'border-navy-border bg-navy-surface-2/50') }}">
                        <p class="text-small font-medium text-cream mb-1">{{ __('traveler_verifications.document_type_'.$type) }}</p>
                        <p class="text-caption mb-2 {{ $needsResubmission ? 'text-danger' : ($present ? 'text-gold' : 'text-cream/60') }}">
                            @if($needsResubmission)
                                {{ __('traveler_verifications.document_needs_resubmission') }}
                            @elseif($present)
                                {{ __('traveler_verifications.document_uploaded') }}
                            @else
                                {{ __('traveler_verifications.document_missing') }}
                            @endif
                        </p>

                        <input type="file" wire:model="documentUploads.{{ $type }}" accept="image/jpeg,image/png,application/pdf" class="block w-full text-caption text-cream/75 file:mr-2 file:rounded-lg file:border-0 file:bg-navy-surface-2 file:px-3 file:py-1.5 file:text-caption file:text-gold">
                        @error('documentUploads.'.$type) <p role="alert" class="text-caption text-danger mt-1">{{ $message }}</p> @enderror

                        <button
                            type="button"
                            wire:click="uploadDocument('{{ $type }}')"
                            wire:loading.attr="disabled"
                            wire:target="uploadDocument('{{ $type }}'), documentUploads.{{ $type }}"
                            class="mt-2 min-h-11 w-full bg-gold text-void rounded-lg px-3 py-2 text-caption font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                        >
                            <span wire:loading.remove wire:target="uploadDocument('{{ $type }}')">{{ $present ? __('traveler_verifications.document_replace_button') : __('traveler_verifications.document_upload_button') }}</span>
                            <span wire:loading wire:target="uploadDocument('{{ $type }}')">...</span>
                        </button>
                    </div>
                @endforeach
            </div>
        </div>
    @endif
</div>
