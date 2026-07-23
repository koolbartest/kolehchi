<?php

namespace App\Services\Telegram\Commands;

use App\Exceptions\Advertisement\AdvertisementEligibilityException;
use App\Models\Advertisement;
use App\Services\AdvertisementService;
use App\Services\Telegram\AdvertisementDraftStore;
use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use RuntimeException;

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
 * initial status. All of that is AdvertisementService::create()'s
 * responsibility alone — this class only maps the three exceptions it can
 * throw to a safe chat message (Slice 11C-B-2).
 *
 * The actor is re-resolved via TelegramActorResolver on every single step,
 * including `/confirm` itself (not cached in the draft) — if the Telegram
 * account is unlinked mid-conversation, the very next interaction aborts
 * the draft safely instead of silently continuing on stale identity.
 *
 * Phase 2 Slice 11C-B-2 — `/confirm` is now wired to
 * AdvertisementService::create(). Product decision on draft retention
 * (explicit, not inferred):
 * - A validation/authorization/eligibility rejection keeps the draft —
 *   the same actor is still validly linked and can fix the issue (join
 *   the channel, wait out the monthly quota, get unsuspended) and retry
 *   `/confirm` without re-typing everything.
 * - The Telegram account becoming unlinked is different and always
 *   clears the draft immediately: it is keyed only by telegram_user_id,
 *   so if that Telegram account later links to a *different* platform
 *   User, a retained draft would silently get submitted under the wrong
 *   owner. There is no "fix and retry" for this case — the user must
 *   re-link and restart with `/post`.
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

    private const LOCK_TTL_SECONDS = 15;

    public function __construct(
        private readonly AdvertisementDraftStore $drafts,
        private readonly TelegramActorResolver $actorResolver,
        private readonly TelegramClient $telegram,
        private readonly AdvertisementService $advertisementService,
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
     * Phase 2 Slice 11C-B-2 — the only place AdvertisementService::create()
     * is ever called from Telegram. Cache::lock() serializes concurrent/
     * duplicate `/confirm` attempts for the same telegram_user_id: if the
     * first attempt succeeds, it clears the draft before releasing the
     * lock, so a second attempt (a genuine double-tap, or a retried
     * Telegram update with a different update_id — the same-update_id case
     * is already deduped upstream in Slice 11A) finds no draft and safely
     * no-ops instead of creating a second Advertisement. A non-blocking
     * lock attempt is used (not ->block()) so a queue worker is never tied
     * up waiting; a caller that loses the race is simply told to retry
     * shortly.
     */
    public function confirm(int $chatId, int $telegramUserId): void
    {
        $lock = Cache::lock("telegram_ad_confirm:{$telegramUserId}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId) {
            $this->processConfirmation($chatId, $telegramUserId);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.post_confirm_in_progress'));
        }
    }

    private function processConfirmation(int $chatId, int $telegramUserId): void
    {
        $draft = $this->drafts->get($telegramUserId);

        if ($draft === null || $draft['step'] !== 'confirm') {
            $this->telegram->sendMessage($chatId, __('telegram.post_no_active_draft'));

            return;
        }

        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            // Unlinked mid-flow: always clear, never retained — see the
            // class docblock for why this differs from every other
            // rejection branch below.
            $this->drafts->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.post_confirm_unlinked'));

            return;
        }

        try {
            $advertisement = $this->advertisementService->create($actor, $draft['data']);
        } catch (AdvertisementEligibilityException $e) {
            $this->telegram->sendMessage($chatId, __('advertisements.'.$e->reason));

            return;
        } catch (AuthorizationException $e) {
            $this->telegram->sendMessage($chatId, __('telegram.post_not_authorized'));

            return;
        } catch (RuntimeException $e) {
            $this->telegram->sendMessage($chatId, __('telegram.post_invalid_draft'));

            return;
        }

        $this->drafts->forget($telegramUserId);

        $this->telegram->sendMessage($chatId, __('advertisements.create_success', ['status' => $advertisement->status]));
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
            // Actual submission only ever happens via the dedicated
            // `/confirm` command (see confirm()/processConfirmation()) —
            // any plain-text reply at this step just re-shows the summary.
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
