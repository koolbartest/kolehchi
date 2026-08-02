{{-- Phase 17A — display-only. Reads App\Models\AdvertisementTelegramPublication
     rows already written by PublishAdvertisementToTelegramJob/
     RetractAdvertisementTelegramPublicationsJob; writes nothing, no action
     buttons. Never shows chat_id (internal Telegram identifier) — only
     destination label, status, sent/retracted timestamps, and message id. --}}
@if($advertisement->telegramPublications->isEmpty())
    <span class="text-xs text-gray-400">{{ __('admin.advertisements_telegram_empty') }}</span>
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
                <div class="text-gray-400">
                    {{ __('admin.advertisements_telegram_message_id') }}: #{{ $publication->telegram_message_id }}
                </div>
            </div>
        @endforeach
    </div>
@endif
