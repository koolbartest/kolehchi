{{-- Kolehchi traveler-review — new admin advertisement detail page. Same
     dark navy/gold Admin Shell system already used by
     livewire/admin/traveler-verification-review.blade.php. The "Traveler
     document review" section only renders for a traveler-type
     advertisement. --}}
<div x-data="{ rejecting: false, suspending: false, requestingDocs: false, resubmitting: false, rejectingDocs: false }">
    <a href="{{ route('admin.advertisements') }}" class="inline-flex items-center gap-1.5 text-small text-cream/75 hover:text-gold transition-colors mb-4">
        <x-heroicon-o-arrow-right class="w-4 h-4 shrink-0" width="16" height="16" aria-hidden="true" />
        {{ __('admin.advertisements_back_to_list') }}
    </a>

    <h1 class="text-h2 md:text-h1 font-bold text-cream mb-6">{{ __('admin.advertisements_detail_title') }}</h1>

    @if(session('advertisement_review_status'))
        <div role="status" class="mb-4 flex items-center gap-2 rounded-lg bg-navy-surface-2 border border-gold/30 text-gold px-4 py-3 text-small font-medium">
            <x-heroicon-o-check-circle class="w-4 h-4 shrink-0" width="16" height="16" aria-hidden="true" />
            {{ __('admin.advertisement_action_'.session('advertisement_review_status')) }}
        </div>
    @endif

    @php
        $statusBadge = [
            'pending_review' => ['icon' => 'clock', 'class' => 'bg-navy-surface-2 border border-gold/30 text-gold'],
            'published' => ['icon' => 'check-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream'],
            'rejected' => ['icon' => 'x-circle', 'class' => 'bg-navy-surface-2 border border-danger/40 text-danger'],
            'suspended' => ['icon' => 'exclamation-triangle', 'class' => 'bg-navy-surface-2 border border-gold/30 text-gold'],
            'expired' => ['icon' => 'no-symbol', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
            'archived' => ['icon' => 'archive-box', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
        ][$advertisement->status] ?? ['icon' => 'clock', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'];
    @endphp

    <div class="bg-navy-surface border border-navy-border rounded-2xl shadow-elevated p-5 md:p-6 space-y-6">
        {{-- خلاصه آگهی/مالک --}}
        <div class="flex flex-wrap justify-between items-start gap-3 pb-4 border-b border-navy-border">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-identification class="w-5 h-5 shrink-0" width="20" height="20" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <p class="font-bold text-cream truncate">{{ $advertisement->title }}</p>
                    <p class="text-caption text-cream/75 break-all">{{ $advertisement->user?->name ?? __('advertisements.unknown_owner') }} — {{ $advertisement->user?->email }}</p>
                </div>
            </div>
            <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusBadge['class'] }}">
                <x-dynamic-component :component="'heroicon-o-'.$statusBadge['icon']" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                {{ __('advertisements.status_'.$advertisement->status) }}
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-small">
            <div>
                <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('advertisements.field_origin_country') }} / {{ __('advertisements.field_origin_city') }}</p>
                <p class="text-cream">{{ $advertisement->origin_country ?? '—' }} / {{ $advertisement->origin_city ?? '—' }}</p>
            </div>
            <div>
                <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('advertisements.field_destination_country') }} / {{ __('advertisements.field_destination_city') }}</p>
                <p class="text-cream">{{ $advertisement->destination_country ?? '—' }} / {{ $advertisement->destination_city ?? '—' }}</p>
            </div>
            <div>
                <p class="flex items-center gap-1.5 text-caption text-cream/75 uppercase tracking-wide mb-1">
                    <x-heroicon-o-calendar class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                    {{ __('admin.advertisements_col_route') }}
                </p>
                <p class="text-cream">{{ $advertisement->travel_date?->toDateString() ?? '—' }}</p>
            </div>
            @if($advertisement->rejection_reason)
                <div>
                    <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('admin.reject_reason_label') }}</p>
                    <p class="text-small text-danger">{{ $advertisement->rejection_reason }}</p>
                </div>
            @endif
        </div>

        {{-- اقدامات مدیریتی آگهی --}}
        <div class="flex flex-wrap gap-2 items-start pt-4 border-t border-navy-border" x-data="{ rejecting: false, suspending: false }">
            @can('approve', $advertisement)
                @if($advertisement->isPendingReview())
                    <button
                        type="button"
                        wire:click="approve"
                        wire:loading.attr="disabled"
                        wire:target="approve"
                        onclick="return confirm('{{ __('admin.confirm_approve') }}')"
                        class="min-h-11 bg-gold text-void rounded-lg px-4 py-2.5 text-small font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="approve">{{ __('admin.approve') }}</span>
                        <span wire:loading wire:target="approve">...</span>
                    </button>
                @endif
            @endcan

            @can('reject', $advertisement)
                @if($advertisement->isPendingReview())
                    <div class="flex flex-col gap-1.5">
                        <button type="button" @click="rejecting = !rejecting" class="min-h-11 border border-navy-border rounded-lg px-4 py-2.5 text-small text-cream hover:border-danger hover:text-danger transition-colors self-start">
                            {{ __('admin.reject') }}
                        </button>
                        <div x-show="rejecting" x-cloak class="flex items-start gap-2">
                            <div class="flex-1">
                                <textarea wire:model="rejectReason" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors" rows="2" placeholder="{{ __('admin.reject_reason_placeholder') }}"></textarea>
                                @error('rejectReason') <p role="alert" class="text-caption text-danger mt-1">{{ $message }}</p> @enderror
                            </div>
                            <button type="button" wire:click="reject" onclick="return confirm('{{ __('admin.confirm_reject') }}')" class="min-h-11 inline-flex items-center text-danger text-caption border border-danger/40 rounded-lg px-3 py-2 hover:bg-danger/10 transition-colors">
                                {{ __('admin.submit_reject') }}
                            </button>
                        </div>
                    </div>
                @endif
            @endcan

            @can('suspend', $advertisement)
                @if($advertisement->isPublished())
                    <div class="flex flex-col gap-1.5">
                        <button type="button" @click="suspending = !suspending" class="min-h-11 border border-navy-border rounded-lg px-4 py-2.5 text-small text-cream hover:border-gold hover:text-gold transition-colors self-start">
                            {{ __('admin.suspend') }}
                        </button>
                        <div x-show="suspending" x-cloak class="flex items-start gap-2">
                            <div class="flex-1">
                                <textarea wire:model="suspendReason" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors" rows="2" placeholder="{{ __('admin.suspend_reason_placeholder') }}"></textarea>
                            </div>
                            <button type="button" wire:click="suspend" onclick="return confirm('{{ __('admin.confirm_suspend') }}')" class="min-h-11 inline-flex items-center text-gold text-caption border border-gold/40 rounded-lg px-3 py-2 hover:bg-navy-surface-2 transition-colors">
                                {{ __('admin.submit_suspend') }}
                            </button>
                        </div>
                    </div>
                @endif
            @endcan

            @can('restore', $advertisement)
                @if($advertisement->isSuspended())
                    <button type="button" wire:click="restore" onclick="return confirm('{{ __('admin.confirm_restore') }}')" class="min-h-11 bg-gold text-void rounded-lg px-4 py-2.5 text-small font-medium hover:bg-gold-dark transition-colors">
                        {{ __('admin.restore') }}
                    </button>
                @endif
            @endcan

            @can('archive', $advertisement)
                @if(! $advertisement->isPendingReview() && ! $advertisement->isArchived())
                    <button type="button" wire:click="archive" onclick="return confirm('{{ __('admin.confirm_archive') }}')" class="min-h-11 border border-navy-border rounded-lg px-4 py-2.5 text-small text-cream/75 hover:text-cream hover:border-gold transition-colors">
                        {{ __('admin.archive') }}
                    </button>
                @endif
            @endcan
        </div>
    </div>

    {{-- بخش خصوصی بازبینی مدارک مسافر --}}
    @if($advertisement->type === 'traveler')
        <div class="bg-navy-surface border border-navy-border rounded-2xl shadow-elevated p-5 md:p-6 space-y-6 mt-6">
            <h2 class="text-h3 font-bold text-cream flex items-center gap-2">
                <x-heroicon-o-shield-check class="w-5 h-5 text-gold shrink-0" width="20" height="20" aria-hidden="true" />
                {{ __('admin.traveler_documents_section_title') }}
            </h2>

            @php
                $uploadedTypes = $verification ? $verification->documents->pluck('document_type')->all() : [];
                $requiredTypes = $this->documentTypes();
                $uploadedCount = count(array_intersect($requiredTypes, $uploadedTypes));
                $docStatusBadge = [
                    'awaiting_documents' => 'bg-navy-surface-2 border border-gold/30 text-gold',
                    'documents_submitted' => 'bg-navy-surface-2 border border-navy-border text-cream',
                    'under_review' => 'bg-navy-surface-2 border border-gold/30 text-gold',
                    'approved' => 'bg-navy-surface-2 border border-navy-border text-cream',
                    'rejected' => 'bg-navy-surface-2 border border-danger/40 text-danger',
                    'resubmission_requested' => 'bg-navy-surface-2 border border-danger/40 text-danger',
                ];
            @endphp

            <div class="flex flex-wrap items-center justify-between gap-3">
                <p class="text-cream">
                    {{ __('admin.traveler_documents_checklist', ['count' => $uploadedCount, 'total' => count($requiredTypes)]) }}
                </p>
                @if($verification && $verification->document_status)
                    <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap {{ $docStatusBadge[$verification->document_status] ?? 'bg-navy-surface-2 border border-navy-border text-cream/75' }}">
                        {{ __('admin.traveler_document_status_'.$verification->document_status) }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap bg-navy-surface-2 border border-navy-border text-cream/75">
                        {{ __('admin.traveler_document_status_not_started') }}
                    </span>
                @endif
            </div>

            {{-- چک‌لیست ۴ مدرک --}}
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @foreach($requiredTypes as $type)
                    @php($present = in_array($type, $uploadedTypes, true))
                    <div class="rounded-xl border p-3 flex items-center justify-between gap-2 {{ $present ? 'border-gold/30 bg-navy-surface-2' : 'border-navy-border bg-navy-surface-2/50' }}">
                        <div class="min-w-0">
                            <p class="text-small text-cream">{{ __('traveler_verifications.document_type_'.$type) }}</p>
                            <p class="text-caption {{ $present ? 'text-gold' : 'text-cream/60' }}">
                                {{ $present ? __('admin.traveler_document_present') : __('admin.traveler_document_missing') }}
                            </p>
                        </div>
                        @if($present && $verification)
                            <a href="{{ route('traveler-verifications.documents.show', [$verification, $type]) }}" target="_blank" rel="noopener" class="shrink-0 text-caption text-gold hover:text-gold-light font-medium transition-colors">
                                {{ __('admin.traveler_document_view') }}
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($verification && $verification->document_admin_message)
                <div>
                    <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('admin.traveler_documents_latest_message') }}</p>
                    <p class="text-small text-cream">{{ $verification->document_admin_message }}</p>
                </div>
            @endif

            {{-- ارسال پیام/درخواست مدارک --}}
            @can('viewAnyStatus', \App\Models\TravelerVerification::class)
                <div class="pt-4 border-t border-navy-border">
                    <button type="button" @click="requestingDocs = !requestingDocs" class="min-h-11 border border-gold/30 rounded-lg px-4 py-2.5 text-small text-gold hover:bg-navy-surface-2 transition-colors">
                        {{ __('admin.traveler_documents_request_button') }}
                    </button>
                    <div x-show="requestingDocs" x-cloak class="mt-2 flex items-start gap-2">
                        <div class="flex-1">
                            <textarea wire:model="adminMessage" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors" rows="2" placeholder="{{ __('admin.traveler_documents_request_placeholder') }}"></textarea>
                            @error('adminMessage') <p role="alert" class="text-caption text-danger mt-1">{{ $message }}</p> @enderror
                        </div>
                        <button type="button" wire:click="sendDocumentRequest" class="min-h-11 inline-flex items-center bg-gold text-void text-caption rounded-lg px-3 py-2 font-medium hover:bg-gold-dark transition-colors">
                            {{ __('admin.traveler_documents_send') }}
                        </button>
                    </div>
                </div>
            @endcan

            @if($verification)
                {{-- درخواست ارسال مجدد مدارک مشخص --}}
                @can('manageDocumentReview', $verification)
                    <div class="pt-4 border-t border-navy-border">
                        <button type="button" @click="resubmitting = !resubmitting" class="min-h-11 border border-navy-border rounded-lg px-4 py-2.5 text-small text-cream hover:border-gold hover:text-gold transition-colors">
                            {{ __('admin.traveler_documents_resubmission_button') }}
                        </button>
                        <div x-show="resubmitting" x-cloak class="mt-2 space-y-2">
                            <div class="flex flex-wrap gap-3">
                                @foreach($requiredTypes as $type)
                                    <label class="inline-flex items-center gap-1.5 text-small text-cream">
                                        <input type="checkbox" wire:model="resubmissionTypes" value="{{ $type }}" class="rounded border-navy-border bg-navy-surface-2 text-gold focus:ring-gold">
                                        {{ __('traveler_verifications.document_type_'.$type) }}
                                    </label>
                                @endforeach
                            </div>
                            @error('resubmissionTypes') <p role="alert" class="text-caption text-danger">{{ $message }}</p> @enderror
                            <textarea wire:model="resubmissionMessage" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors" rows="2" placeholder="{{ __('admin.traveler_documents_resubmission_placeholder') }}"></textarea>
                            @error('resubmissionMessage') <p role="alert" class="text-caption text-danger">{{ $message }}</p> @enderror
                            <button type="button" wire:click="requestResubmission" class="min-h-11 inline-flex items-center border border-gold/40 text-gold text-caption rounded-lg px-3 py-2 hover:bg-navy-surface-2 transition-colors">
                                {{ __('admin.traveler_documents_send') }}
                            </button>
                        </div>
                    </div>
                @endcan

                {{-- تأیید/رد بازبینی مدارک --}}
                <div class="flex flex-wrap gap-2 items-start pt-4 border-t border-navy-border">
                    @can('manageDocumentReview', $verification)
                        <button
                            type="button"
                            wire:click="approveDocumentReview"
                            onclick="return confirm('{{ __('admin.traveler_documents_confirm_approve') }}')"
                            @if($uploadedCount < count($requiredTypes)) disabled @endif
                            class="min-h-11 bg-gold text-void rounded-lg px-4 py-2.5 text-small font-medium hover:bg-gold-dark transition-colors disabled:opacity-40 disabled:cursor-not-allowed"
                        >
                            {{ __('admin.traveler_documents_approve') }}
                        </button>

                        <div class="flex flex-col gap-1.5">
                            <button type="button" @click="rejectingDocs = !rejectingDocs" class="min-h-11 border border-navy-border rounded-lg px-4 py-2.5 text-small text-cream hover:border-danger hover:text-danger transition-colors self-start">
                                {{ __('admin.traveler_documents_reject') }}
                            </button>
                            <div x-show="rejectingDocs" x-cloak class="flex items-start gap-2">
                                <div class="flex-1">
                                    <textarea wire:model="rejectDocumentReason" class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors" rows="2" placeholder="{{ __('admin.traveler_documents_reject_placeholder') }}"></textarea>
                                    @error('rejectDocumentReason') <p role="alert" class="text-caption text-danger mt-1">{{ $message }}</p> @enderror
                                </div>
                                <button type="button" wire:click="rejectDocumentReviewAction" class="min-h-11 inline-flex items-center text-danger text-caption border border-danger/40 rounded-lg px-3 py-2 hover:bg-danger/10 transition-colors">
                                    {{ __('admin.submit_reject') }}
                                </button>
                            </div>
                        </div>
                    @endcan
                </div>
            @endif
        </div>
    @endif
</div>
