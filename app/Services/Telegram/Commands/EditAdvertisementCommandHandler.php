<?php

namespace App\Services\Telegram\Commands;

use App\Http\Resources\AdvertisementResource;
use App\Models\Advertisement;
use App\Models\User;
use App\Services\AdvertisementQueryService;
use App\Services\AdvertisementService;
use App\Services\Telegram\AdvertisementEditStore;
use App\Services\Telegram\TelegramActorResolver;
use App\Services\Telegram\TelegramClient;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Phase 16E — text-based, multi-step Advertisement editing flow for the
 * advertisement's own owner, mirroring
 * App\Services\Telegram\Commands\PostAdvertisementCommandHandler's per-field
 * conversation shape (Phase 2 Slice 11C-B-1) and
 * App\Services\Telegram\Commands\CancelAdvertisementCommandHandler's
 * list → select-by-validated-id → explicit-confirm shape (Phase 16D) —
 * not callback-query/inline-button infrastructure, which does not exist
 * anywhere in this project.
 *
 * The only domain operation this class ever calls is
 * App\Services\AdvertisementService::update() — the exact same method
 * App\Http\Livewire\Advertisements\Edit (Website) already calls. Every
 * business rule (ownership, account standing, which material fields exist,
 * the automatic published-traveler → pending_review reversion on material
 * change, the audit log entry) belongs to that Service/
 * App\Models\Advertisement::booted() alone; this class only collects the
 * same fields the Website form collects, shows a diff, and maps
 * AuthorizationException to a safe chat message — exactly like every other
 * Telegram command handler in this project already does for its own
 * Service call.
 *
 * Editable fields are exactly Advertisement::MATERIAL_FIELDS minus
 * `meta_json` — the same set App\Http\Livewire\Advertisements\Edit::rules()
 * exposes to the owner on the Website, and the same set
 * PostAdvertisementCommandHandler already collects at creation time. No new
 * field, no new constraint invented for Telegram.
 *
 * Editable *statuses*: AdvertisementService::update() itself places no
 * status restriction on an owner edit (Website's Edit component shows the
 * "Edit" link for any status the owner can view — see
 * resources/views/livewire/advertisements/my-advertisements.blade.php).
 * This handler nonetheless narrows *its own* selectable set to
 * pending_review/published — the same EDITABLE_STATUSES
 * CancelAdvertisementCommandHandler already uses for the identical reason
 * documented on AdvertisementService::cancelByOwner(): these are the two
 * states a listing is still "alive" from its owner's own Telegram-facing
 * perspective; expired/cancelled(archived)/rejected/suspended are already
 * either outside the owner's control or already terminal. This is a
 * narrowing of *what this Telegram command offers*, not a change to
 * AdvertisementPolicy::update() or AdvertisementService::update() — the
 * Website continues to allow editing any status exactly as before.
 *
 * Ownership is enforced structurally, not by an extra ownership check: every
 * lookup in this class goes through editableQuery(), which always passes
 * `['user_id' => $actor->id]` to AdvertisementQueryService::query() — see
 * that method's docblock for why this constrains the result to the actor's
 * own rows even when the actor also happens to be staff (moderator/admin/
 * owner-role). This is deliberate and required by Phase 16E: unlike
 * AdvertisementPolicy::update() (which also permits staff to edit *any*
 * advertisement via canModerate()), this public owner-facing Telegram
 * command must never let a staff member edit someone else's advertisement
 * through it — a staff member acting on someone else's advertisement must
 * still go through the Website admin/moderation surface, never this
 * command. Since every advertisement this class ever resolves already
 * satisfies user_id === $actor->id by construction, AdvertisementPolicy::
 * update()'s canModerate() branch is structurally unreachable from here.
 *
 * `/editads` lists the caller's own currently editable advertisements
 * (pending_review or published).
 *
 * `/editad <id>` validates the id against ownership and the same
 * editable-state precondition, snapshots the advertisement's current
 * editable field values into the session, and prompts for the first field
 * — mirrors CancelAdvertisementCommandHandler::request()'s exact
 * "unknown id and another owner's id are indistinguishable" precedent.
 *
 * Each plain-text reply during an active session answers the current step:
 * `-` keeps the field's current value unchanged; any other text is
 * validated with the exact same shape-only rules PostAdvertisementCommandHandler
 * already applies per field, then stored. After the last field, a summary
 * of only the fields that actually changed (old → new) is shown, or an
 * explicit "no changes" notice if none did — the entire "show the proposed
 * changes before saving" requirement is satisfied by this diff, computed
 * from the same session data `/confirmedit` itself uses, so what is shown
 * is always exactly what would be saved.
 *
 * `/confirmedit` takes no argument — it acts only on whatever session was
 * already validated and cached for this telegram_user_id, with the target
 * advertisement re-fetched and re-validated (ownership + editable state)
 * fresh immediately before calling AdvertisementService::update(). This
 * closes the "tampered/stale session" surface the same way Phase 16D's
 * `/confirmcancel` already does: there is no user-suppliable id at this
 * step to tamper with. If nothing was actually changed (every step was
 * skipped), no Service call is made at all — an empty edit is reported back
 * as a no-op, not persisted, and never audited, since there is nothing to
 * apply. Cache::lock() around the confirmation (keyed by telegram_user_id,
 * the same non-blocking-lock idiom PostAdvertisementCommandHandler/
 * CancelAdvertisementCommandHandler already use) serializes a genuine
 * double-tap; the session being forgotten immediately after a successful
 * apply (or after any terminal rejection) is what makes a second,
 * sequential `/confirmedit` — including a repeated Telegram update —
 * safely report "nothing pending" instead of applying or auditing a second
 * time.
 *
 * `/abortedit` explicitly discards an in-progress session. A session also
 * expires naturally after AdvertisementEditStore's own 30-minute TTL — a
 * stale session is handled identically to no session ever having existed.
 *
 * Never exposes phone/contact information, internal moderation notes,
 * reviewer identity, or another user's data — every message here is built
 * only from the advertisement's own already-owner-visible fields (the same
 * ones Website's own Edit form already shows this exact owner).
 */
class EditAdvertisementCommandHandler
{
    private const RESULTS_LIMIT = 10;

    private const LOCK_TTL_SECONDS = 15;

    private const EDITABLE_STATUSES = [
        Advertisement::STATUS_PENDING_REVIEW,
        Advertisement::STATUS_PUBLISHED,
    ];

    /**
     * Ordered conversation steps — Advertisement::MATERIAL_FIELDS minus
     * `meta_json`, identical set and order to
     * PostAdvertisementCommandHandler::STEPS (minus that class's own
     * `confirm` position quirk — kept here too for the same reason: a
     * single well-known "we are done collecting, show the summary" marker).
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

    public function __construct(
        private readonly AdvertisementEditStore $sessions,
        private readonly TelegramActorResolver $actorResolver,
        private readonly AdvertisementQueryService $advertisements,
        private readonly AdvertisementService $advertisementService,
        private readonly TelegramClient $telegram,
    ) {
    }

    public function list(int $chatId, int $telegramUserId): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $items = $this->editableQuery($actor)->take(self::RESULTS_LIMIT)->get();

        if ($items->isEmpty()) {
            $this->telegram->sendMessage($chatId, __('telegram.edit_empty'));

            return;
        }

        $lines = [__('telegram.edit_title')];

        foreach ($items as $advertisement) {
            $resolved = (new AdvertisementResource($advertisement))->resolve();

            $lines[] = __('telegram.edit_item', [
                'id' => $resolved['id'],
                'type' => $resolved['type'],
                'title' => $resolved['title'],
                'status' => $resolved['status'],
            ]);
        }

        $lines[] = __('telegram.edit_footer');

        $this->telegram->sendMessage($chatId, implode("\n\n", $lines));
    }

    public function start(int $chatId, int $telegramUserId, string $argument): void
    {
        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        if ($this->sessions->get($telegramUserId) !== null) {
            $this->telegram->sendMessage($chatId, __('telegram.edit_session_already_active'));

            return;
        }

        $argument = trim($argument);

        if ($argument === '' || ! ctype_digit($argument)) {
            $this->telegram->sendMessage($chatId, __('telegram.edit_invalid_id'));

            return;
        }

        $advertisement = $this->editableQuery($actor)->find((int) $argument);

        if (! $advertisement) {
            $this->telegram->sendMessage($chatId, __('telegram.edit_not_found'));

            return;
        }

        $original = $this->snapshot($advertisement);

        $this->sessions->put($telegramUserId, [
            'advertisement_id' => $advertisement->id,
            'step' => 'type',
            'original' => $original,
            'data' => $original,
        ]);

        $this->telegram->sendMessage($chatId, __('telegram.edit_started', ['title' => $advertisement->title])
            ."\n\n".$this->promptMessage('type', $original));
    }

    public function abort(int $chatId, int $telegramUserId): void
    {
        if ($this->sessions->get($telegramUserId) === null) {
            $this->telegram->sendMessage($chatId, __('telegram.edit_no_active_session'));

            return;
        }

        $this->sessions->forget($telegramUserId);

        $this->telegram->sendMessage($chatId, __('telegram.edit_aborted'));
    }

    public function confirm(int $chatId, int $telegramUserId): void
    {
        $lock = Cache::lock("telegram_ad_edit_confirm:{$telegramUserId}", self::LOCK_TTL_SECONDS);

        $acquired = $lock->get(function () use ($chatId, $telegramUserId) {
            $this->processConfirmation($chatId, $telegramUserId);
        });

        if ($acquired === false) {
            $this->telegram->sendMessage($chatId, __('telegram.edit_confirm_in_progress'));
        }
    }

    /**
     * Routed here by TelegramCommandRouter for any plain-text (non-`/…`)
     * message while this telegram_user_id has an active edit session —
     * mirrors PostAdvertisementCommandHandler::handleStepInput() exactly,
     * including deliberately not re-querying the advertisement here (only
     * at start()/confirm()): mid-flow field prompts use the one-time
     * `original` snapshot already taken, never a fresh read.
     */
    public function handleStepInput(int $chatId, int $telegramUserId, string $text): void
    {
        $session = $this->sessions->get($telegramUserId);

        if ($session === null) {
            return;
        }

        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->sessions->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $step = $session['step'];

        if ($step === 'confirm') {
            // Actual submission only ever happens via the dedicated
            // `/confirmedit` command — any plain-text reply at this step
            // just re-shows the summary.
            $this->telegram->sendMessage($chatId, $this->summaryMessage($session));

            return;
        }

        $value = trim($text);

        if ($step === 'type') {
            $value = strtolower($value);
        }

        if ($value !== '-') {
            $error = $this->validateStep($step, $value);

            if ($error !== null) {
                $this->telegram->sendMessage($chatId, $error);

                return;
            }

            $session['data'][$step] = $value;
        }

        $session['step'] = $this->nextStep($step);

        $this->sessions->put($telegramUserId, $session);

        if ($session['step'] === 'confirm') {
            $this->telegram->sendMessage($chatId, $this->summaryMessage($session));

            return;
        }

        $this->telegram->sendMessage($chatId, $this->promptMessage($session['step'], $session['original']));
    }

    private function processConfirmation(int $chatId, int $telegramUserId): void
    {
        $session = $this->sessions->get($telegramUserId);

        if ($session === null || $session['step'] !== 'confirm') {
            $this->telegram->sendMessage($chatId, __('telegram.edit_nothing_pending'));

            return;
        }

        $actor = $this->actorResolver->resolve($telegramUserId);

        if (! $actor) {
            $this->sessions->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.not_linked'));

            return;
        }

        $advertisement = $this->editableQuery($actor)->find($session['advertisement_id']);

        if (! $advertisement) {
            $this->sessions->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.edit_not_editable'));

            return;
        }

        $changes = $this->changedFields($session);

        if ($changes === []) {
            $this->sessions->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.edit_no_changes'));

            return;
        }

        try {
            $this->advertisementService->update($actor, $advertisement, $changes);
        } catch (AuthorizationException) {
            $this->sessions->forget($telegramUserId);
            $this->telegram->sendMessage($chatId, __('telegram.edit_not_authorized'));

            return;
        }

        $this->sessions->forget($telegramUserId);

        // Fail open: AdvertisementService::update() has already committed by
        // this point, so nothing here can ever roll it back. A Telegram-side
        // failure sending this final success message is logged and
        // swallowed, never left to propagate — mirrors the same
        // Log::warning-not-throw convention CancelAdvertisementCommandHandler
        // (Phase 16D) already uses for its own best-effort send.
        try {
            $this->telegram->sendMessage($chatId, __('telegram.edit_success', ['title' => $advertisement->title]));
        } catch (Throwable $e) {
            Log::warning('Telegram advertisement edit confirmation could not be sent.', [
                'advertisement_id' => $advertisement->id,
                'exception' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The single shared scoping rule list()/start()/processConfirmation()
     * all use: the caller's own advertisements, restricted to the exact two
     * statuses this command offers editing for — see the class docblock for
     * why this is narrower than AdvertisementPolicy::update() itself.
     */
    private function editableQuery(User $actor): Builder
    {
        return $this->advertisements
            ->query($actor, ['user_id' => $actor->id])
            ->whereIn('status', self::EDITABLE_STATUSES);
    }

    /**
     * One-time snapshot of the advertisement's current editable field
     * values, taken at session start — mirrors
     * App\Http\Livewire\Advertisements\Edit::mount()'s identical prefill
     * conversion (null → '-' display token, Carbon date → 'Y-m-d' string,
     * decimal price → plain string).
     */
    private function snapshot(Advertisement $advertisement): array
    {
        return [
            'type' => $advertisement->type,
            'title' => $advertisement->title,
            'origin_country' => $advertisement->origin_country ?? '-',
            'origin_city' => $advertisement->origin_city ?? '-',
            'destination_country' => $advertisement->destination_country ?? '-',
            'destination_city' => $advertisement->destination_city ?? '-',
            'travel_date' => $advertisement->travel_date?->toDateString() ?? '-',
            'description' => $advertisement->description ?? '-',
            'price' => $advertisement->price !== null ? (string) $advertisement->price : '-',
            'currency' => $advertisement->currency ?? '-',
        ];
    }

    /**
     * Fields whose session `data` value actually differs from the
     * `original` snapshot. `-` (the "keep unchanged" token) never reaches
     * `data` for a step the owner actually answered — see
     * handleStepInput() — so every value here is either the field's own
     * pre-existing (validated at creation/last edit time) value or a
     * freshly validated one the owner just typed; never the literal
     * string "-".
     */
    private function changedFields(array $session): array
    {
        $changes = [];

        foreach (self::STEPS as $step) {
            if ($step === 'confirm') {
                continue;
            }

            if ($session['data'][$step] !== $session['original'][$step]) {
                $changes[$step] = $session['data'][$step];
            }
        }

        return $changes;
    }

    private function nextStep(string $currentStep): string
    {
        $index = array_search($currentStep, self::STEPS, true);

        return self::STEPS[$index + 1];
    }

    private function promptMessage(string $step, array $original): string
    {
        return __('telegram.edit_prompt_'.$step, ['current' => $original[$step]]);
    }

    /**
     * The exact same shape rules PostAdvertisementCommandHandler::
     * validateStep()/AdvertisementController::materialFieldRules()/
     * Livewire\Advertisements\Edit::rules() already apply per field — no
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
            return __('telegram.edit_invalid_value', ['error' => $validator->errors()->first('value')]);
        }

        return null;
    }

    private function summaryMessage(array $session): string
    {
        $lines = [];

        foreach (self::STEPS as $step) {
            if ($step === 'confirm') {
                continue;
            }

            if ($session['data'][$step] !== $session['original'][$step]) {
                $lines[] = __('telegram.edit_summary_line', [
                    'field' => __('telegram.post_field_'.$step),
                    'old' => $session['original'][$step],
                    'new' => $session['data'][$step],
                ]);
            }
        }

        if ($lines === []) {
            return implode("\n\n", [
                __('telegram.edit_summary_title'),
                __('telegram.edit_summary_no_changes'),
                __('telegram.edit_summary_footer'),
            ]);
        }

        return implode("\n\n", [
            __('telegram.edit_summary_title'),
            implode("\n", $lines),
            __('telegram.edit_summary_footer'),
        ]);
    }
}
