{{-- بازطراحی بصری صفحهٔ بازبینی یک درخواست احرازهویت مسافر — همان سیستم
     تیره/طلایی Admin Shell تأییدشده. هیچ Action/Policy/Route ای تغییر
     نکرده — فقط Markup/کلاس‌ها، بعلاوهٔ دو خط توضیحی تازه (بدون منطق
     تازه) که صراحتاً یادآوری می‌کنند تأیید این درخواست فقط برای همین
     آگهی/سفر معتبر است — مطابق قاعدهٔ محصول «هر آگهی مسافر تأیید
     مستقل خودش را لازم دارد» (رجوع به commit 530697f). --}}
<div x-data="{ rejecting: false }">
    <a href="{{ route('admin.traveler-verifications') }}" class="inline-flex items-center gap-1.5 text-small text-cream/75 hover:text-gold transition-colors mb-4">
        <x-heroicon-o-arrow-right class="w-4 h-4 shrink-0" width="16" height="16" aria-hidden="true" />
        {{ __('admin.traveler_verifications_back_to_list') }}
    </a>

    <h1 class="text-h2 md:text-h1 font-bold text-cream mb-6">{{ __('admin.traveler_verifications_detail_title') }}</h1>

    @if(session('traveler_verification_status'))
        <div role="status" class="mb-4 flex items-center gap-2 rounded-lg bg-navy-surface-2 border border-gold/30 text-gold px-4 py-3 text-small font-medium">
            <x-heroicon-o-check-circle class="w-4 h-4 shrink-0" width="16" height="16" aria-hidden="true" />
            {{ __('admin.verification_action_'.session('traveler_verification_status')) }}
        </div>
    @endif

    @php
        $statusBadge = [
            'pending' => ['icon' => 'clock', 'class' => 'bg-navy-surface-2 border border-gold/30 text-gold'],
            'approved' => ['icon' => 'check-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream'],
            'rejected' => ['icon' => 'x-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
            'expired' => ['icon' => 'no-symbol', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
            'cancelled' => ['icon' => 'minus-circle', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'],
        ][$verification->status] ?? ['icon' => 'clock', 'class' => 'bg-navy-surface-2 border border-navy-border text-cream/75'];
    @endphp

    <div class="bg-navy-surface border border-navy-border rounded-2xl shadow-elevated p-5 md:p-6 space-y-6">
        {{-- متقاضی --}}
        <div class="flex flex-wrap justify-between items-start gap-3 pb-4 border-b border-navy-border">
            <div class="flex items-center gap-3 min-w-0">
                <span class="flex items-center justify-center w-10 h-10 rounded-full bg-navy-surface-2 text-gold shrink-0">
                    <x-heroicon-o-identification class="w-5 h-5 shrink-0" width="20" height="20" aria-hidden="true" />
                </span>
                <div class="min-w-0">
                    <p class="font-bold text-cream truncate">{{ $verification->user?->name ?? __('traveler_verifications.unknown_owner') }}</p>
                    <p class="text-caption text-cream/75 break-all">{{ $verification->user?->email }}</p>
                </div>
            </div>
            <span class="inline-flex items-center gap-1.5 text-caption font-medium px-2.5 py-1 rounded-full whitespace-nowrap {{ $statusBadge['class'] }}">
                <x-dynamic-component :component="'heroicon-o-'.$statusBadge['icon']" class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                {{ __('traveler_verifications.status_'.$verification->status) }}
            </span>
        </div>

        {{-- آگهی/سفر مرتبط — تأکید بصری چون تأیید این درخواست فقط دقیقاً
             همین آگهی را مجاز می‌کند، نه هیچ آگهی دیگر کاربر (حتی با
             مسیر/تاریخ یکسان). --}}
        <div class="rounded-xl border p-4 {{ $verification->advertisement ? 'border-gold/30 bg-navy-surface-2' : 'border-navy-border bg-navy-surface-2/50' }}">
            <p class="flex items-center gap-1.5 text-caption text-cream/75 uppercase tracking-wide mb-2">
                <x-heroicon-o-paper-clip class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                {{ __('traveler_verifications.field_advertisement') }}
            </p>
            @if($verification->advertisement)
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="min-w-0">
                        <p class="text-cream font-medium truncate">{{ $verification->advertisement->title }}</p>
                        <p class="text-caption text-cream/75">
                            #{{ $verification->advertisement->id }}
                            &middot;
                            {{ __('advertisements.status_'.$verification->advertisement->status) }}
                        </p>
                    </div>
                    @if($verification->advertisement->isPubliclyVisible())
                        <a href="{{ route('advertisements.show', $verification->advertisement) }}" target="_blank" rel="noopener" class="shrink-0 text-small text-gold hover:text-gold-light font-medium transition-colors">
                            {{ __('traveler_verifications.field_advertisement_view_link') }}
                        </a>
                    @endif
                </div>
                <p class="text-caption text-cream/60 mt-2">{{ __('traveler_verifications.field_advertisement_scope_note') }}</p>
            @else
                <p class="text-cream/75 text-small">{{ __('traveler_verifications.field_no_advertisement') }}</p>
                <p class="text-caption text-cream/60 mt-2">{{ __('traveler_verifications.field_no_advertisement_note') }}</p>
            @endif
        </div>

        {{-- مسیر/تاریخ/تماس --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-small">
            <div>
                <p class="flex items-center gap-1.5 text-caption text-cream/75 uppercase tracking-wide mb-1">
                    <x-heroicon-o-calendar class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                    {{ __('traveler_verifications.field_flight_date') }}
                </p>
                <p class="text-cream">{{ $verification->flight_date?->toDateString() ?? '—' }}</p>
            </div>

            <div>
                <p class="flex items-center gap-1.5 text-caption text-cream/75 uppercase tracking-wide mb-1">
                    <x-heroicon-o-map-pin class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                    {{ __('advertisements.field_origin_country') }} / {{ __('advertisements.field_origin_city') }}
                </p>
                <p class="text-cream">{{ $verification->origin_country ?? '—' }} / {{ $verification->origin_city ?? '—' }}</p>
            </div>

            <div>
                <p class="flex items-center gap-1.5 text-caption text-cream/75 uppercase tracking-wide mb-1">
                    <x-heroicon-o-map-pin class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                    {{ __('advertisements.field_destination_country') }} / {{ __('advertisements.field_destination_city') }}
                </p>
                <p class="text-cream">{{ $verification->destination_country ?? '—' }} / {{ $verification->destination_city ?? '—' }}</p>
            </div>

            <div>
                <p class="flex items-center gap-1.5 text-caption text-cream/75 uppercase tracking-wide mb-1">
                    <x-heroicon-o-phone class="w-3.5 h-3.5 shrink-0" width="14" height="14" aria-hidden="true" />
                    {{ __('traveler_verifications.field_contact_phone') }}
                </p>
                <p class="text-cream">{{ $verification->contact_phone ?? '—' }}</p>
            </div>

            <div>
                <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('traveler_verifications.field_created_at') }}</p>
                <p class="text-cream">{{ $verification->created_at?->format('Y-m-d H:i') ?? '—' }}</p>
            </div>

            <div>
                <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('traveler_verifications.field_reviewer') }}</p>
                <p class="text-cream">{{ $verification->reviewedBy?->name ?? __('traveler_verifications.field_no_reviewer') }}</p>
            </div>

            <div>
                <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('traveler_verifications.field_reviewed_at') }}</p>
                <p class="text-cream">{{ $verification->reviewed_at?->format('Y-m-d H:i') ?? __('traveler_verifications.field_no_reviewer') }}</p>
            </div>

            @if($verification->isApproved())
                <div>
                    <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('traveler_verifications.field_due_for_expiration_from') }}</p>
                    <p class="text-gold font-medium">{{ $verification->flight_date->copy()->addDays(2)->toDateString() }}</p>
                </div>
            @endif
        </div>

        @if($verification->notes)
            <div>
                <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('traveler_verifications.field_notes') }}</p>
                <p class="text-small text-cream">{{ $verification->notes }}</p>
            </div>
        @endif

        @if($verification->rejection_reason)
            <div>
                <p class="text-caption text-cream/75 uppercase tracking-wide mb-1">{{ __('traveler_verifications.field_rejection_reason') }}</p>
                <p class="text-small text-danger">{{ $verification->rejection_reason }}</p>
            </div>
        @endif

        <div class="flex flex-wrap gap-2 items-start pt-4 border-t border-navy-border">
            @can('approve', $verification)
                @if($verification->isPending())
                    <button
                        type="button"
                        wire:click="approve"
                        wire:loading.attr="disabled"
                        wire:target="approve"
                        onclick="return confirm('{{ __('admin.confirm_approve_verification') }}')"
                        class="min-h-11 bg-gold text-void rounded-lg px-4 py-2.5 text-small font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        <span wire:loading.remove wire:target="approve">{{ __('admin.approve') }}</span>
                        <span wire:loading wire:target="approve">...</span>
                    </button>
                @endif
            @endcan

            @can('reject', $verification)
                @if($verification->isPending())
                    <div class="flex flex-col gap-1.5">
                        <button
                            type="button"
                            @click="rejecting = !rejecting"
                            class="min-h-11 border border-navy-border rounded-lg px-4 py-2.5 text-small text-cream hover:border-danger hover:text-danger transition-colors self-start"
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
                                    class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                                    rows="2"
                                    placeholder="{{ __('admin.verification_reject_reason_placeholder') }}"
                                ></textarea>
                                @error('rejectReason') <p role="alert" class="text-caption text-danger mt-1">{{ $message }}</p> @enderror
                            </div>
                            <button
                                type="button"
                                wire:click="reject"
                                wire:loading.attr="disabled"
                                wire:target="reject"
                                onclick="return confirm('{{ __('admin.confirm_reject_verification') }}')"
                                class="min-h-11 inline-flex items-center text-danger text-caption border border-danger/40 rounded-lg px-3 py-2 hover:bg-danger/10 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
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
                        class="min-h-11 text-cream/75 border border-navy-border rounded-lg px-4 py-2.5 text-small hover:text-cream hover:border-gold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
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
                        class="min-h-11 text-cream/75 border border-navy-border rounded-lg px-4 py-2.5 text-small hover:text-cream hover:border-gold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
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
                <span class="text-caption text-cream/75">{{ __('admin.no_actions_available') }}</span>
            @endif
        </div>
    </div>
</div>
