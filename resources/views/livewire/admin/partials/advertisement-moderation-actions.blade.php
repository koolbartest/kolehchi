{{--
    مثل partials/user-row-actions.blade.php: $advertisement صریح از View
    والد پاس داده می‌شود (نه از طریق $this داخل خود این Partial). هر دکمه
    فقط وقتی رندر می‌شود که هم Policy واقعی (@can) و هم وضعیت فعلی آگهی
    (@if isPendingReview/isPublished/...) اجازه بدهد — شرط دوم فقط برای
    تجربه کاربری (پنهان‌کردن دکمه‌ای که در Service حتماً شکست می‌خورد)
    است، نه یک مرز امنیتی مستقل؛ AdvertisementService خودش دوباره و
    مستقل هر انتقال را بررسی می‌کند.

    بازطراحی بصری: فقط کلاس‌های ظاهری تغییر کرده‌اند (سیستم تیره/طلایی
    Admin Shell) — هیچ wire:click/Policy/Validation ای دست‌نخورده نمانده.
--}}
<div class="flex flex-wrap gap-2 items-start" x-data="{ rejecting: false, suspending: false }">
    @can('approve', $advertisement)
        @if($advertisement->isPendingReview())
            <button
                type="button"
                wire:click="approve({{ $advertisement->id }})"
                wire:loading.attr="disabled"
                wire:target="approve({{ $advertisement->id }})"
                onclick="return confirm('{{ __('admin.confirm_approve') }}')"
                class="inline-flex items-center min-h-11 text-caption bg-gold text-void rounded-lg px-3 py-1.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="approve({{ $advertisement->id }})">{{ __('admin.approve') }}</span>
                <span wire:loading wire:target="approve({{ $advertisement->id }})">...</span>
            </button>
        @endif
    @endcan

    @can('reject', $advertisement)
        @if($advertisement->isPendingReview())
            <div class="flex flex-col gap-1.5">
                <button
                    type="button"
                    @click="rejecting = !rejecting"
                    class="min-h-11 text-caption border border-navy-border rounded-lg px-3 py-1.5 text-cream hover:border-danger hover:text-danger transition-colors self-start"
                    :aria-expanded="rejecting.toString()"
                    aria-controls="reject-panel-{{ $advertisement->id }}"
                >
                    {{ __('admin.reject') }}
                </button>
                <div id="reject-panel-{{ $advertisement->id }}" x-show="rejecting" x-cloak class="flex items-start gap-2">
                    <div class="flex-1">
                        <label for="reject-reason-{{ $advertisement->id }}" class="sr-only">{{ __('admin.reject_reason_label') }}</label>
                        <textarea
                            id="reject-reason-{{ $advertisement->id }}"
                            wire:model="rejectReasons.{{ $advertisement->id }}"
                            class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            rows="2"
                            placeholder="{{ __('admin.reject_reason_placeholder') }}"
                        ></textarea>
                        @error('reject_reason_'.$advertisement->id) <p role="alert" class="text-caption text-danger mt-1">{{ $message }}</p> @enderror
                    </div>
                    <button
                        type="button"
                        wire:click="reject({{ $advertisement->id }})"
                        wire:loading.attr="disabled"
                        wire:target="reject({{ $advertisement->id }})"
                        onclick="return confirm('{{ __('admin.confirm_reject') }}')"
                        class="min-h-11 inline-flex items-center text-danger text-caption border border-danger/40 rounded-lg px-3 py-2 hover:bg-danger/10 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {{ __('admin.submit_reject') }}
                    </button>
                </div>
            </div>
        @endif
    @endcan

    @can('suspend', $advertisement)
        @if($advertisement->isPublished())
            <div class="flex flex-col gap-1.5">
                <button
                    type="button"
                    @click="suspending = !suspending"
                    class="min-h-11 text-caption border border-navy-border rounded-lg px-3 py-1.5 text-cream hover:border-gold hover:text-gold transition-colors self-start"
                    :aria-expanded="suspending.toString()"
                    aria-controls="suspend-panel-{{ $advertisement->id }}"
                >
                    {{ __('admin.suspend') }}
                </button>
                <div id="suspend-panel-{{ $advertisement->id }}" x-show="suspending" x-cloak class="flex items-start gap-2">
                    <div class="flex-1">
                        <label for="suspend-reason-{{ $advertisement->id }}" class="sr-only">{{ __('admin.suspend_reason_label') }}</label>
                        <textarea
                            id="suspend-reason-{{ $advertisement->id }}"
                            wire:model="suspendReasons.{{ $advertisement->id }}"
                            class="w-full rounded-lg border border-navy-border bg-navy-surface-2 px-3 py-2 text-small text-cream placeholder:text-cream/50 focus:outline-none focus:ring-2 focus:ring-gold focus:border-gold transition-colors"
                            rows="2"
                            placeholder="{{ __('admin.suspend_reason_placeholder') }}"
                        ></textarea>
                        @error('suspend_reason_'.$advertisement->id) <p role="alert" class="text-caption text-danger mt-1">{{ $message }}</p> @enderror
                    </div>
                    <button
                        type="button"
                        wire:click="suspend({{ $advertisement->id }})"
                        wire:loading.attr="disabled"
                        wire:target="suspend({{ $advertisement->id }})"
                        onclick="return confirm('{{ __('admin.confirm_suspend') }}')"
                        class="min-h-11 inline-flex items-center text-gold text-caption border border-gold/40 rounded-lg px-3 py-2 hover:bg-navy-surface-2 transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {{ __('admin.submit_suspend') }}
                    </button>
                </div>
            </div>
        @endif
    @endcan

    @can('restore', $advertisement)
        @if($advertisement->isSuspended())
            <button
                type="button"
                wire:click="restore({{ $advertisement->id }})"
                wire:loading.attr="disabled"
                wire:target="restore({{ $advertisement->id }})"
                onclick="return confirm('{{ __('admin.confirm_restore') }}')"
                class="inline-flex items-center min-h-11 text-caption bg-gold text-void rounded-lg px-3 py-1.5 font-medium hover:bg-gold-dark transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="restore({{ $advertisement->id }})">{{ __('admin.restore') }}</span>
                <span wire:loading wire:target="restore({{ $advertisement->id }})">...</span>
            </button>
        @endif
    @endcan

    @can('archive', $advertisement)
        @if(! $advertisement->isPendingReview() && ! $advertisement->isArchived())
            <button
                type="button"
                wire:click="archive({{ $advertisement->id }})"
                wire:loading.attr="disabled"
                wire:target="archive({{ $advertisement->id }})"
                onclick="return confirm('{{ __('admin.confirm_archive') }}')"
                class="inline-flex items-center min-h-11 text-caption border border-navy-border rounded-lg px-3 py-1.5 text-cream/75 hover:text-cream hover:border-gold transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="archive({{ $advertisement->id }})">{{ __('admin.archive') }}</span>
                <span wire:loading wire:target="archive({{ $advertisement->id }})">...</span>
            </button>
        @endif
    @endcan

    @php
        $hasAnyAction = auth()->user()->can('approve', $advertisement)
            || auth()->user()->can('reject', $advertisement)
            || auth()->user()->can('suspend', $advertisement)
            || auth()->user()->can('restore', $advertisement)
            || auth()->user()->can('archive', $advertisement);
    @endphp
    @if(! $hasAnyAction)
        <span class="text-caption text-cream/75">{{ __('admin.no_actions_available') }}</span>
    @endif
</div>
