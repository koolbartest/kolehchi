<?php

namespace App\Services\Telegram\Commands;

use App\Models\Advertisement;
use App\Services\Telegram\AdvertisementDraftStore;
use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Phase 2 Slice 11C-B-1 — text-only conversation skeleton for creating an
 * Advertisement via Telegram. Collects exactly the same fields Website/API
 * collect today (Advertisement::MATERIAL_FIELDS minus `meta_json`, which
 * neither entry point collects — see the docblock of
 * App\Http\Livewire\Advertisements\Create, Slice 7's explicit product
 * decision that Slice 11C-B does not revisit), validated with the same
 * shape-only rules as AdvertisementController::materialFieldRules()/
 * Livewire\Advertisements\Create::rules() — no new required field, no new
 * constraint, invented for Telegram.
 *
 * This handler decides nothing business-related: not eligibility (channel
 * membership/monthly quota/Registered Traveler — Slice 11C-A), not
 * authorization (active account/email verified), not the advertisement's
 * initial status. All of that is Slice 11C-B-2's responsibility, entirely
 * inside AdvertisementService::create() at the moment `/confirm` is
 * actually wired to it. In this slice, reaching the final `confirm` step
 * only shows a summary of the shape-valid data collected so far — sending
 * `/confirm` right now does nothing (Slice 11C-B-2 wires it), which is the
 * deliberate boundary between the two slices.
 *
 * The actor is re-resolved via TelegramActorResolver on every single step
 * (not cached in the draft) — if the Telegram account is unlinked
 * mid-conversation, the very next message aborts the draft safely instead
 * of silently continuing on stale identity.
 */
class PostAdvertisementCommandHandler
{
    /**
     * Ordered conversation steps — mirrors Advertisement::MATERIAL_FIELDS
     * minus `meta_json`. 'type' and 'title' are the only required steps,
     * matching the two rule sets referenced above exactly.
     */
    private const STEPS = [
        'type',
        'title',
        'origin_country',
        'origin_city',
        'destination_country',
        'destination_city',
        'travel_date',
        'description',
        'price',
        'currency',
        'confirm',
    ];

    private const REQUIRED_STEPS = ['type', 'title'];

    public function __construct(
        private readonly AdvertisementDraftStore $drafts,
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
            $this->telegram->sendMessage($chatId, __('telegram.post_draft_already_active'));

            return;
        }

        $this->drafts->put($telegramUserId, ['step' => 'type', 'data' => []]);

        $this->telegram->sendMessage($chatId, __('telegram.post_prompt_type'));
    }

    public function cancel(int $chatId, int $telegramUserId): void
    {
        if ($this->drafts->get($telegramUserId) === null) {
            $this->telegram->sendMessage($chatId, __('telegram.post_no_active_draft'));

            return;
        }

        $this->drafts->forget($telegramUserId);

        $this->telegram->sendMessage($chatId, __('telegram.post_cancelled'));
    }

    /**
     * Routed here by TelegramCommandRouter for any plain-text (non-`/…`)
     * message — a no-op if this telegram_user_id has no active draft.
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
            // /confirm itself is not wired to AdvertisementService::create()
            // until Slice 11C-B-2 — any plain-text reply here just re-shows
            // the summary/instructions.
            $this->telegram->sendMessage($chatId, $this->summaryMessage($draft['data']));

            return;
        }

        $value = trim($text);

        if ($step === 'type') {
            $value = strtolower($value);
        }

        $isRequired = in_array($step, self::REQUIRED_STEPS, true);
        $isSkipToken = $value === '' || $value === '-';

        // '-' is reserved exclusively as the skip token for optional steps;
        // a required step never treats it as skip nor as literal content
        // (otherwise a title of literally "-" would silently pass shape
        // validation, since "-" is itself a valid non-empty string).
        if ($isSkipToken && $isRequired) {
            $this->telegram->sendMessage($chatId, __('telegram.post_required_field'));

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

        $this->telegram->sendMessage($chatId, __('telegram.post_prompt_'.$draft['step']));
    }

    private function nextStep(string $currentStep): string
    {
        $index = array_search($currentStep, self::STEPS, true);

        return self::STEPS[$index + 1];
    }

    /**
     * The exact same shape rules AdvertisementController::materialFieldRules()/
     * Livewire\Advertisements\Create::rules() already apply per field — no
     * new constraint invented for Telegram.
     */
    private function validateStep(string $step, string $value): ?string
    {
        $rules = match ($step) {
            'type' => ['required', Rule::in(Advertisement::TYPES)],
            'title' => ['required', 'string', 'max:255'],
            'origin_country' => ['nullable', 'string', 'max:2'],
            'origin_city' => ['nullable', 'string', 'max:255'],
            'destination_country' => ['nullable', 'string', 'max:2'],
            'destination_city' => ['nullable', 'string', 'max:255'],
            'travel_date' => ['nullable', 'date'],
            'description' => ['nullable', 'string'],
            'price' => ['nullable', 'numeric', 'min:0'],
            'currency' => ['nullable', 'string', 'max:3'],
            default => ['nullable', 'string'],
        };

        $validator = Validator::make(['value' => $value], ['value' => $rules]);

        if ($validator->fails()) {
            return __('telegram.post_invalid_value', ['error' => $validator->errors()->first('value')]);
        }

        return null;
    }

    private function summaryMessage(array $data): string
    {
        $lines = [__('telegram.post_summary_title')];

        foreach (self::STEPS as $step) {
            if ($step === 'confirm') {
                continue;
            }

            $lines[] = __('telegram.post_summary_line', [
                'field' => __('telegram.post_field_'.$step),
                'value' => $data[$step] ?? '-',
            ]);
        }

        $lines[] = __('telegram.post_summary_footer');

        return implode("\n", $lines);
    }
}
