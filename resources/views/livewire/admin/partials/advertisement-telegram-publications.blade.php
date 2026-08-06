{{-- Phase 17A — reads App\Models\AdvertisementTelegramPublication rows
     already written by PublishAdvertisementToTelegramJob/
     RetractAdvertisementTelegramPublicationsJob. Never shows chat_id
     (internal Telegram identifier) — only destination label, status,
     sent/retracted timestamps, and message id.

     Phase 17D — one action added below: a manual, cleanup-only
     Retract/Retry button. @can already re-checks AdvertisementPolicy::
     retractTelegramPublication() server-side (refuses a still-published
     advertisement — see that Policy method's docblock); the "has a
     still-sent publication" @if here is UX-only, mirroring every other
     action in advertisement-moderation-actions.blade.php — the real
     eligibility check lives in AdvertisementService::
     retractTelegramPublicationsManually(). --}}
@if($advertisement->telegramPublications->isEmpty())
    <span class="text-xs text-gray-500">{{ __('admin.advertisements_telegram_empty') }}</span>
@else
    <div class="space-y-1">
        @foreach($advertisement->telegramPublications as $publication)
            <div class="text-xs border rounded px-2 py-1 bg-gray-50" wire:key="tg-pub-{{ $publication->id }}">
                <div class="flex justify-between items-center gap-2">
                    <span class="font-semibold">{{ __('admin.advertisements_telegram_destination_'.$publication->destination) }}</span>
                    <span class="{{ $publication->isRetracted() ? 'text-gray-500' : 'text-green-700 font-semibold' }}">
                        {{ __('admin.advertisements_telegram_status_'.$publication->status) }}
                    </span>
                </div>
                <div class="text-gray-500">
                    {{ __('admin.advertisements_telegram_sent_at') }}: {{ $publication->created_at->format('Y-m-d H:i') }}
                </div>
                @if($publication->retracted_at)
                    <div class="text-gray-500">
                        {{ __('admin.advertisements_telegram_retracted_at') }}: {{ $publication->retracted_at->format('Y-m-d H:i') }}
                    </div>
                @endif
                <div class="text-gray-500">
                    {{ __('admin.advertisements_telegram_message_id') }}: #{{ $publication->telegram_message_id }}
                </div>
            </div>
        @endforeach
    </div>
@endif

@can('retractTelegramPublication', $advertisement)
    @if($advertisement->telegramPublications->contains(fn ($publication) => $publication->isSent()))
        <button
            type="button"
            wire:click="retractTelegramPublications({{ $advertisement->id }})"
            wire:loading.attr="disabled"
            wire:target="retractTelegramPublications({{ $advertisement->id }})"
            onclick="return confirm('{{ __('admin.confirm_telegram_retract') }}')"
            class="mt-1 inline-flex items-center min-h-11 text-xs text-brand-red border rounded px-2 py-1 disabled:opacity-50 disabled:cursor-not-allowed"
        >
            <span wire:loading.remove wire:target="retractTelegramPublications({{ $advertisement->id }})">{{ __('admin.advertisements_telegram_retract_action') }}</span>
            <span wire:loading wire:target="retractTelegramPublications({{ $advertisement->id }})">...</span>
        </button>
    @endif
@endcan
