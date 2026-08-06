{{--
    مثل partials/user-row-actions.blade.php: $advertisement صریح از View
    والد پاس داده می‌شود (نه از طریق $this داخل خود این Partial). هر دکمه
    فقط وقتی رندر می‌شود که هم Policy واقعی (@can) و هم وضعیت فعلی آگهی
    (@if isPendingReview/isPublished/...) اجازه بدهد — شرط دوم فقط برای
    تجربه کاربری (پنهان‌کردن دکمه‌ای که در Service حتماً شکست می‌خورد)
    است، نه یک مرز امنیتی مستقل؛ AdvertisementService خودش دوباره و
    مستقل هر انتقال را بررسی می‌کند.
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
                class="inline-flex items-center min-h-11 text-green-700 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
            >
                <span wire:loading.remove wire:target="approve({{ $advertisement->id }})">{{ __('admin.approve') }}</span>
                <span wire:loading wire:target="approve({{ $advertisement->id }})">...</span>
            </button>
        @endif
    @endcan

    @can('reject', $advertisement)
        @if($advertisement->isPendingReview())
            <div class="flex flex-col gap-1">
                <button
                    type="button"
                    @click="rejecting = !rejecting"
                    class="min-h-11 text-brand-red text-sm self-start"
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
                            class="border rounded p-2 w-full text-sm"
                            rows="2"
                            placeholder="{{ __('admin.reject_reason_placeholder') }}"
                        ></textarea>
                        @error('reject_reason_'.$advertisement->id) <p role="alert" class="text-brand-red text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <button
                        type="button"
                        wire:click="reject({{ $advertisement->id }})"
                        wire:loading.attr="disabled"
                        wire:target="reject({{ $advertisement->id }})"
                        onclick="return confirm('{{ __('admin.confirm_reject') }}')"
                        class="inline-flex items-center min-h-11 text-brand-red text-xs border rounded px-2 py-1 disabled:opacity-50 disabled:cursor-not-allowed"
                    >
                        {{ __('admin.submit_reject') }}
                    </button>
                </div>
            </div>
        @endif
    @endcan

    @can('suspend', $advertisement)
        @if($advertisement->isPublished())
            <div class="flex flex-col gap-1">
                <button
                    type="button"
                    @click="suspending = !suspending"
                    class="min-h-11 text-yellow-700 text-sm self-start"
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
                            class="border rounded p-2 w-full text-sm"
                            rows="2"
                            placeholder="{{ __('admin.suspend_reason_placeholder') }}"
                        ></textarea>
                        @error('suspend_reason_'.$advertisement->id) <p role="alert" class="text-brand-red text-xs mt-1">{{ $message }}</p> @enderror
                    </div>
                    <button
                        type="button"
                        wire:click="suspend({{ $advertisement->id }})"
                        wire:loading.attr="disabled"
                        wire:target="suspend({{ $advertisement->id }})"
                        onclick="return confirm('{{ __('admin.confirm_suspend') }}')"
                        class="inline-flex items-center min-h-11 text-yellow-700 text-xs border rounded px-2 py-1 disabled:opacity-50 disabled:cursor-not-allowed"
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
                class="inline-flex items-center min-h-11 text-green-700 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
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
                class="inline-flex items-center min-h-11 text-gray-700 text-sm disabled:opacity-50 disabled:cursor-not-allowed"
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
        <span class="text-xs text-gray-500">{{ __('admin.no_actions_available') }}</span>
    @endif
</div>
