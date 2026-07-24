<?php

namespace App\Services\Telegram\Commands;

use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use App\Services\Telegram\TravelerVerificationDraftStore;
use Illuminate\Support\Facades\Validator;

/**
 * Phase 2 Slice 11D-2 — text-only conversation skeleton for creating a
 * TravelerVerification (Registered Traveler) request via Telegram, mirroring
 * App\Services\Telegram\Commands\PostAdvertisementCommandHandler's shape and
 * every one of its documented decisions (re-resolve the actor on every
 * step, '-' as the one reserved skip token, shape-only per-step validation
 * copied verbatim from the existing rule set, no business logic decided
 * here). Collects exactly TravelerVerification::MATERIAL_FIELDS minus
 * `advertisement_id` — deliberately never collected from Telegram (explicit
 * product decision: linking a request to one of the user's own advertisements
 * requires a real dropdown of that user's eligible advertisements, which a
 * plain-text chat conversation cannot offer safely; the field stays
 * nullable in the database and this handler always omits it, so no
 * Advertisement is ever read, linked, approved, or otherwise touched by
 * this flow). No passport/ID/ticket/document field exists on
 * TravelerVerification::MATERIAL_FIELDS at all, and none is added here;
 * `contact_phone` is the one field a caller types directly into the chat,
 * same as they would type it into the website form.
 *
 * `/confirmverification` (Slice 11D-3) is the only place
 * TravelerVerificationService::register() will ever be called from
 * Telegram — this class does not call it. `/cancelverification` here only
 * discards an in-progress draft (mirrors `/cancel`); cancelling an
 * already-submitted pending/approved request is out of this slice's scope
 * (Slice 11D-4).
 *
 * This class knows nothing about Advertisement/AdvertisementDraftStore and
 * never will — the "only one draft of either kind per telegram_user_id"
 * invariant is a cross-cutting routing concern owned entirely by
 * TelegramCommandRouter (see its docblock), not duplicated here. start()
 * assumes that gate has already passed by the time it runs.
 */
class TravelerVerificationCommandHandler
{
    /**
     * Ordered conversation steps — TravelerVerification::MATERIAL_FIELDS
     * minus `advertisement_id` (see class docblock). `flight_date` is the
     * only required step, matching
     * TravelerVerificationController::materialFieldRules() exactly.
     */
    private const STEPS = [
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'flight_date',
        'contact_phone',
        'notes',
        'confirm',
    ];

    private const REQUIRED_STEPS = ['flight_date'];

    public function __construct(
        private readonly TravelerVerificationDraftStore $drafts,
        private readonly TelegramActorResolver $actorResolver,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function start(int $chatId, int $telegramUserId): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        if ($this->drafts->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_draft_already_active'));

            return;
        }

        $this->drafts->put($telegramUserId, ['step' => 'origin_country', 'data' => []]);

        $this->telegram->sendMessage($chatId, __('telegram.verify_prompt_origin_country'));
    }

    /**
     * Discards an in-progress draft only. Cancelling an already-submitted
     * pending/approved TravelerVerification record is not part of this
     * slice (see class docblock) — that behavior is added in Slice 11D-4.
     */
    public function cancel(int $chatId, int $telegramUserId): void
    {
        if ($this->drafts->get($telegramUserId) === null) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_no_active_draft'));

            return;
        }

        $this->drafts->forget($telegramUserId);

        $this->telegram->sendMessage($chatId, __('telegram.verify_cancelled'));
    }

    /**
     * Routed here by TelegramCommandRouter for any plain-text (non-`/…`)
     * message when this telegram_user_id has an active
     * TravelerVerificationDraftStore draft — a no-op otherwise.
     */
    public function handleStepInput(int $chatId, int $telegramUserId, string $text): void
    {
        $draft = $this->drafts->get($telegramUserId);

        if ($draft === null) {
            return;
        }

        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->drafts->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $step = $draft['step'];

        if ($step === 'confirm') {
            // Submission only ever happens via `/confirmverification`
            // (Slice 11D-3) — any plain-text reply here just re-shows the
            // summary, same pattern as PostAdvertisementCommandHandler.
            $this->telegram->sendMessage($chatId, $this->summaryMessage($draft['data']));

            return;
        }

        $value = trim($text);

        $isRequired = in_array($step, self::REQUIRED_STEPS, true);
        $isSkipToken = $value === '' || $value === '-';

        if ($isSkipToken && $isRequired) {
            $this->telegram->sendMessage($chatId, __('telegram.verify_required_field'));

            return;
        }

        if (! $isSkipToken) {
            $error = $this->validateStep($step, $value);

            if ($error !== null) {
                $this->telegram->sendMessage($chatId, $error);

                return;
            }
        }

        $draft['data'][$step] = $isSkipToken ? null : $value;
        $draft['step'] = $this->nextStep($step);

        $this->drafts->put($telegramUserId, $draft);

        if ($draft['step'] === 'confirm') {
            $this->telegram->sendMessage($chatId, $this->summaryMessage($draft['data']));

            return;
        }

        $this->telegram->sendMessage($chatId, __('telegram.verify_prompt_'.$draft['step']));
    }

    private function nextStep(string $currentStep): string
    {
        $index = array_search($currentStep, self::STEPS, true);

        return self::STEPS[$index + 1];
    }

    /**
     * The exact same shape rules
     * TravelerVerificationController::materialFieldRules() already applies
     * per field — no new constraint invented for Telegram.
     */
    private function validateStep(string $step, string $value): ?string
    {
        $rules = match ($step) {
            'origin_country' => ['nullable', 'string', 'max:2'],
            'origin_city' => ['nullable', 'string', 'max:255'],
            'destination_country' => ['nullable', 'string', 'max:2'],
            'destination_city' => ['nullable', 'string', 'max:255'],
            'flight_date' => ['required', 'date'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'notes' => ['nullable', 'string', 'max:2000'],
            default => ['nullable', 'string'],
        };

        $validator = Validator::make(['value' => $value], ['value' => $rules]);

        if ($validator->fails()) {
            return __('telegram.verify_invalid_value', ['error' => $validator->errors()->first('value')]);
        }

        return null;
    }

    private function summaryMessage(array $data): string
    {
        $lines = [__('telegram.verify_summary_title')];

        foreach (self::STEPS as $step) {
            if ($step === 'confirm') {
                continue;
            }

            $lines[] = __('telegram.verify_summary_line', [
                'field' => __('telegram.verify_field_'.$step),
                'value' => $data[$step] ?? '-',
            ]);
        }

        $lines[] = __('telegram.verify_summary_footer');

        return implode("\n", $lines);
    }
}
