<?php

namespace App\Services;

use App\Jobs\NotifyAdvertisementOwnerJob;
use App\Jobs\RetractAdvertisementTelegramPublicationsJob;
use App\Models\Advertisement;
use App\Models\AdvertisementTelegramPublication;
use App\Models\TravelerVerification;
use App\Models\User;
use App\Services\Telegram\AdvertisementPublisher;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use RuntimeException;

/**
 * تک نقطه مرکزی برای همه گردش‌کار آگهی (ثبت/ویرایش/بازبینی مدیریتی) —
 * طبق الزام معماری Phase 2: وب، API آینده و تلگرام آینده همه باید از
 * همین سرویس عبور کنند تا هیچ قانون کسب‌وکاری در جای دیگر تکرار نشود.
 * App\Services\AuditLogService از Phase 1 صراحتاً «تغییر Advertisement»
 * را جزو مسئولیت خودش اعلام کرده بود (رجوع به docblock آن کلاس) — این
 * سرویس دقیقاً همان تعهد را عملی می‌کند.
 *
 * همه متدها یک $actor صریح می‌گیرند (نه Auth::user() ضمنی مثل الگوی
 * UserManagement Livewire) دقیقاً به این دلیل که تلگرام هیچ Session وب
 * ندارد. Authorization با Gate::forUser($actor)->authorize(...) انجام
 * می‌شود، نه Gate::authorize() که به کاربر لاگین‌شده فعلی وابسته است.
 *
 * محافظت مستقل و تکراری‌بهنظر guardActorIsActive() (پایین): در بررسی
 * این Slice کشف شد که Gate::before ثبت‌شده در AppServiceProvider برای
 * owner/super_admin روی هر Ability ای که در آرایه
 * $selfActionSensitiveAbilities آن فایل نباشد، بدون توجه به نوع Model
 * هدف، به‌طور کامل Bypass ایجاد می‌کند (چون آن Bypass فقط بر اساس نام
 * رشته‌ای Ability تصمیم می‌گیرد). از پنج Ability مدیریتی این سرویس، فقط
 * «suspend» به‌طور تصادفی در آن فهرست استثنا هست؛ approve/reject/
 * restore/archive/create/update نیستند. یعنی یک Owner/Super Admin که
 * خودش Suspended/Banned است (تنها راه ممکن طبق RoleHierarchy: توسط
 * Owner دیگر) می‌توانست از طریق همان Bypass سراسری آگهی بسازد/ویرایش/
 * تأیید کند — درست برخلاف الزام صریح این Slice. چون تغییر آن Gate::before
 * (فایل Phase 1) خارج از Scope این Slice است، این متد به‌جای آن، مستقل
 * و قبل از هر Gate/Policy Call، این قید را مستقیماً و بدون قابلیت
 * Bypass اجرا می‌کند. رجوع به گزارش پایانی این Slice برای جزئیات کامل و
 * پیشنهاد رفع دائمی (که در این Slice اعمال نشده).
 */
class AdvertisementService
{
    public function __construct(
        private readonly AuditLogService $auditLog,
        private readonly AdvertisementEligibilityService $eligibility,
        private readonly AdvertisementContentPolicyService $contentPolicy,
        private readonly AdvertisementPublisher $publisher,
    ) {
    }

    /**
     * قانون محصول Phase 2: بار/همسفر بلافاصله published می‌شوند؛ مسافر
     * همیشه با pending_review شروع می‌شود.
     *
     * Phase 2 Slice 11C-A: بعد از Authorization پایه (مالکیت/نقش/حساب
     * Active) اما قبل از هر نوشتن واقعی، AdvertisementEligibilityService
     * سه قید مرکزی مستقل (عضویت کانال، سهمیه ماهانه، الزام Registered
     * Traveler برای نوع مسافر) را بررسی می‌کند — هر سه پشت Setting
     * پیش‌فرض خاموش، پس در حالت پیش‌فرض این متد هیچ رفتاری نسبت به قبل
     * از این Slice تغییر نمی‌کند. رجوع به docblock آن کلاس برای این‌که
     * چرا این‌جا (نه AdvertisementPolicy) و چرا Exception به‌جای Boolean.
     *
     * Phase 2 Slice 11E-1: اگر نتیجه واقعاً `published` باشد (فقط cargo/
     * companion در این Slice — مسافر با pending_review شروع می‌شود و اینجا
     * هرگز Publish نمی‌شود)، AdvertisementPublisher::publishIfEnabled()
     * صدا زده می‌شود. این فراخوانی عمداً *داخل* همین Transaction است اما
     * خودِ Job (PublishAdvertisementToTelegramJob) با ShouldQueueAfterCommit
     * تضمین می‌کند فقط بعد از Commit موفق واقعاً به صف اضافه شود — اگر این
     * Transaction به هر دلیلی Rollback شود، هیچ Job ای صف نمی‌شود. هیچ
     * خطای Telegram هرگز نمی‌تواند این متد یا این Transaction را Fail کند،
     * چون publishIfEnabled() فقط Dispatch می‌کند (Synchronous نیست) — رجوع
     * به docblock AdvertisementPublisher و PublishAdvertisementToTelegramJob.
     */
    public function create(User $actor, array $data): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('create', Advertisement::class);

        $type = $data['type'] ?? null;

        if (! in_array($type, Advertisement::TYPES, true)) {
            throw new RuntimeException('Invalid advertisement type.');
        }

        $this->contentPolicy->ensureAllowed($type, $data);

        $this->eligibility->ensureEligible($actor, $type);

        $requiresAdminApproval = $type === Advertisement::TYPE_TRAVELER
            && $this->isRestrictedIranCanadaRoute(
                $data['origin_country'] ?? null,
                $data['destination_country'] ?? null,
            );

        $status = $requiresAdminApproval
            ? Advertisement::STATUS_PENDING_REVIEW
            : Advertisement::STATUS_PUBLISHED;

        return DB::transaction(function () use ($actor, $data, $status) {
            $advertisement = new Advertisement($this->onlyMaterialFields($data));

            $advertisement->forceFill([
                'user_id' => $actor->id,
                'status' => $status,
                'published_at' => $status === Advertisement::STATUS_PUBLISHED ? now() : null,
                // Phase 12B-2: computed unconditionally (not gated on
                // $status===published) — calculateExpiresAt() is a pure
                // function of type+travel_date, both already set on
                // $advertisement above via the MATERIAL_FIELDS mass
                // assignment, so a still-pending_review traveler ad gets
                // its correct value pre-computed too; it simply has no
                // effect until approve() (which recomputes anyway) makes
                // the row published, since Advertisement::scopeDueForExpiration()
                // never matches a non-published row regardless of expires_at.
                'expires_at' => $this->calculateExpiresAt($advertisement, now()),
            ]);

            $advertisement->save();

            $this->auditLog->log(
                $actor,
                'advertisement.created',
                Advertisement::class,
                $advertisement->id,
                null,
                ['type' => $advertisement->type, 'status' => $advertisement->status],
            );

            if ($advertisement->isPublished()) {
                $this->publisher->publishIfEnabled($advertisement, 'published');
            }

            return $advertisement;
        });
    }

    /**
     * ویرایش محتوایی توسط مالک یا Staff مجاز. فقط MATERIAL_FIELDS از
     * $data ورودی اعمال می‌شود (نه هر کلید دلخواهی که Caller بفرستد) —
     * این همان مرز واقعی است که مانع Self-approval/Self-publish یک
     * Owner از طریق ارسال status/approved_by در بدنه درخواست می‌شود.
     * بازگشت خودکار آگهی «مسافر» منتشرشده به pending_review در سطح
     * Model (Advertisement::booted()) اجرا می‌شود؛ این متد فقط
     * Authorization + محدودسازی فیلد + Audit را اضافه می‌کند، نه اینکه
     * آن قید را دوباره پیاده‌سازی کند.
     *
     * Phase 17C-2 — when that model-level auto-revert actually fires
     * (published traveler → pending_review), every previously-sent Telegram
     * publication for this advertisement is now retracted too, via the
     * same RetractAdvertisementTelegramPublicationsJob every other
     * deactivating transition already uses (see $revertedFromPublished
     * below). This closes the gap the Phase 16F-A report documented and
     * Phase 17C explicitly deferred. Nothing is published again until a
     * moderator calls approve() — which already dispatches a fresh publish
     * job via publishModeratorEvent(), unconditionally, on every approval —
     * so the "no republish until re-approved, fresh publish after" behavior
     * requires no new code here beyond the retraction dispatch itself.
     * cargo/companion are structurally unaffected: MATERIAL_FIELDS never
     * includes `status`, so $advertisement->wasChanged('status') after this
     * fill()/save() can only ever be true because of exactly this
     * traveler-only booted() side effect (see that method) — never for any
     * other reason, and never for cargo/companion (which never revert).
     */
    public function update(User $actor, Advertisement $advertisement, array $data): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('update', $advertisement);

        $changes = $this->onlyMaterialFields($data);

        $prospectiveContent = array_merge(
            $advertisement->only(Advertisement::MATERIAL_FIELDS),
            $changes,
        );
        $prospectiveType = (string) ($prospectiveContent['type'] ?? $advertisement->type);
        $this->contentPolicy->ensureAllowed($prospectiveType, $prospectiveContent);

        $revertedFromPublished = false;
        $restrictedRouteEditAttempt = false;

        $advertisement = DB::transaction(function () use ($actor, $advertisement, $changes, &$revertedFromPublished, &$restrictedRouteEditAttempt) {
            $trackedKeys = array_merge(array_keys($changes), ['status', 'expires_at']);
            $before = $advertisement->only($trackedKeys);

            $beforeOrigin = $advertisement->origin_country;
            $beforeDestination = $advertisement->destination_country;
            $wasRestrictedRoute = $advertisement->type === Advertisement::TYPE_TRAVELER
                && $this->isRestrictedIranCanadaRoute($beforeOrigin, $beforeDestination);

            // Captured *before* fill()/save(): Eloquent's save() calls
            // syncOriginal() internally, so getOriginal('status') read
            // after save() would already reflect the *new* status (e.g.
            // pending_review, for a traveler ad Advertisement::booted()
            // just reverted) — not the status this edit actually started
            // from. wasPublished must be captured here, before any
            // mutation, to mean what it says.
            $wasPublished = $advertisement->isPublished();

            $advertisement->fill($changes);
            $advertisement->save();

            $isRestrictedRouteNow = $advertisement->type === Advertisement::TYPE_TRAVELER
                && $this->isRestrictedIranCanadaRoute(
                    $advertisement->origin_country,
                    $advertisement->destination_country,
                );

            $restrictedRouteEditAttempt = $wasPublished
                && ! $wasRestrictedRoute
                && $isRestrictedRouteNow
                && (
                    strtoupper(trim((string) $beforeOrigin)) !== strtoupper(trim((string) $advertisement->origin_country))
                    || strtoupper(trim((string) $beforeDestination)) !== strtoupper(trim((string) $advertisement->destination_country))
                );

            if ($restrictedRouteEditAttempt) {
                $this->auditLog->log(
                    $actor,
                    'advertisement.restricted_route_edit_attempt',
                    Advertisement::class,
                    $advertisement->id,
                    [
                        'user_id' => $actor->id,
                        'type' => Advertisement::TYPE_TRAVELER,
                        'origin_country' => $beforeOrigin,
                        'destination_country' => $beforeDestination,
                        'status' => Advertisement::STATUS_PUBLISHED,
                    ],
                    [
                        'user_id' => $actor->id,
                        'type' => Advertisement::TYPE_TRAVELER,
                        'origin_country' => $advertisement->origin_country,
                        'destination_country' => $advertisement->destination_country,
                        'status' => $advertisement->status,
                        'requires_admin_review' => true,
                    ],
                );
            }

            // Phase 17C-2 — captured immediately after this specific
            // save(), before the expires_at recompute below performs a
            // *second* save() (which would reset wasChanged()'s window and
            // lose this signal if read any later than here).
            $revertedFromPublished = $wasPublished && $advertisement->wasChanged('status');

            // Phase 12B-2: recompute only when the ad *was* published
            // immediately before this edit AND travel_date is what
            // actually changed. Checking the pre-edit status (not the
            // post-save one) is what makes every required case fall out
            // correctly with no per-type branching here:
            // - published cargo/companion, travel_date changed → was
            //   published → recompute (and stays published after, since
            //   cargo/companion never revert).
            // - published cargo/companion, unrelated field changed →
            //   wasChanged('travel_date') is false → skip (never silently
            //   extends expiration for an unrelated edit).
            // - published traveler, travel_date changed → was published →
            //   recompute, even though Advertisement::booted() has, in the
            //   same save() above, already reverted status to
            //   pending_review as a side effect — expires_at must still
            //   reflect the *new* travel_date so it is already correct
            //   whenever this ad is re-approved (approve() also
            //   recomputes independently, so this is not the only safety
            //   net, but the value should never be left stale/wrong in
            //   the meantime either).
            // - any advertisement that was already non-published *before*
            //   this edit → skip unconditionally, regardless of what
            //   changed (preserves expires_at exactly as the Phase 12B
            //   analysis specified: untouched while not published).
            // - the submitted travel_date equals the current value →
            //   wasChanged('travel_date') is false regardless of the
            //   above (Eloquent's own dirty-tracking is value-equality
            //   based) — never extends/alters expiration for a no-op
            //   resubmission.
            if ($wasPublished && $advertisement->wasChanged('travel_date')) {
                $recalculated = $this->calculateExpiresAt($advertisement, $advertisement->published_at ?? now());

                if (! $this->isSameInstant($advertisement->expires_at, $recalculated)) {
                    $advertisement->forceFill(['expires_at' => $recalculated])->save();
                }
            }

            $after = $advertisement->only($trackedKeys);

            $this->auditLog->log($actor, 'advertisement.updated', Advertisement::class, $advertisement->id, $before, $after);

            return $advertisement;
        });

        // Phase 17C-2 — dispatched after commit, same convention as every
        // other RetractAdvertisementTelegramPublicationsJob call site in
        // this class.
        if ($revertedFromPublished) {
            RetractAdvertisementTelegramPublicationsJob::dispatch($advertisement->id);
        }

        return $advertisement;
    }

    public function approve(User $actor, Advertisement $advertisement): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('approve', $advertisement);

        if (! $advertisement->isPendingReview()) {
            throw new RuntimeException('Only a pending_review advertisement can be approved.');
        }

        // Per-advertisement Registered Traveler gate (product rule): an
        // approved verification only authorizes the exact advertisement it
        // is linked to via TravelerVerification.advertisement_id — never a
        // different one, even with an identical route/date/user. See
        // AdvertisementEligibilityService::ensureTravelerApprovable()'s
        // docblock for why this lives here (approve()-time, real PK) and
        // not in create()'s eligibility checks.
        if ($advertisement->type === Advertisement::TYPE_TRAVELER) {
            $this->eligibility->ensureTravelerApprovable($advertisement);
            $this->ensureTravelerDocumentReviewComplete($advertisement);
        }

        // Phase 12B-2: recomputed fresh, not merely carried over from
        // create()'s original pre-computation — travel_date may have
        // changed via update() while this ad sat pending_review since
        // then, and the previously-stored value (set back when the row
        // wasn't published yet) must never be trusted as still correct.
        // Same $publishedAt instant is reused for both fields, exactly
        // like published_at already was, so the calculation's fallback
        // branch (for cargo/companion reaching this — see the docblock on
        // calculateExpiresAt() for why that can only happen via a future
        // status transition, not via create()) starts from the same
        // "moment of publish" the published_at column itself records.
        $publishedAt = $advertisement->published_at ?? now();

        $advertisement = $this->transitionAsModerator($actor, $advertisement, 'advertisement.approved', [
            'status' => Advertisement::STATUS_PUBLISHED,
            'published_at' => $publishedAt,
            'rejection_reason' => null,
            'expires_at' => $this->calculateExpiresAt($advertisement, $publishedAt),
        ], function (Advertisement $locked): void {
            if (! $locked->isPendingReview()) {
                throw new RuntimeException('Only a pending_review advertisement can be approved.');
            }
        });

        $this->publishModeratorEvent($advertisement, 'traveler_approved');

        // Phase 16B: personal Telegram DM to the owner, independent of
        // publishModeratorEvent()'s public-broadcast concept above
        // — dispatched for every approved type, not just traveler, and
        // after transitionAsModerator()'s own transaction has already
        // committed. See App\Jobs\NotifyAdvertisementOwnerJob's own
        // docblock for the full fail-open/uniqueness/privacy guarantees.
        NotifyAdvertisementOwnerJob::dispatch($advertisement->id, 'approved');

        return $advertisement;
    }

    public function reject(User $actor, Advertisement $advertisement, ?string $reason = null): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('reject', $advertisement);

        if (! $advertisement->isPendingReview()) {
            throw new RuntimeException('Only a pending_review advertisement can be rejected.');
        }

        $advertisement = $this->transitionAsModerator($actor, $advertisement, 'advertisement.rejected', [
            'status' => Advertisement::STATUS_REJECTED,
            'rejection_reason' => $reason,
        ], function (Advertisement $locked): void {
            if (! $locked->isPendingReview()) {
                throw new RuntimeException('Only a pending_review advertisement can be rejected.');
            }
        });

        NotifyAdvertisementOwnerJob::dispatch($advertisement->id, 'rejected');

        // Phase 16F-A: a pending_review advertisement is never itself
        // published, but it may have been *previously* published (a
        // published traveler ad that a material edit reverted to
        // pending_review — see Advertisement::booted() — can still reach
        // reject() from there). Dispatched unconditionally rather than
        // pre-checked here: the job's own query is what decides whether
        // there is anything to retract, see its docblock.
        RetractAdvertisementTelegramPublicationsJob::dispatch($advertisement->id);

        return $advertisement;
    }

    /**
     * توقف موقت یک آگهی published توسط Moderator — متمایز از reject
     * (که فقط برای pending_review معنا دارد).
     */
    public function suspend(User $actor, Advertisement $advertisement, ?string $reason = null): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('suspend', $advertisement);

        if (! $advertisement->isPublished()) {
            throw new RuntimeException('Only a published advertisement can be suspended.');
        }

        $advertisement = $this->transitionAsModerator($actor, $advertisement, 'advertisement.suspended', [
            'status' => Advertisement::STATUS_SUSPENDED,
            'rejection_reason' => $reason,
        ], function (Advertisement $locked): void {
            if (! $locked->isPublished()) {
                throw new RuntimeException('Only a published advertisement can be suspended.');
            }
        });

        // Phase 16F-A: suspend() is the "staff hide" deactivation path —
        // the precondition above guarantees this advertisement was
        // published immediately before this call.
        RetractAdvertisementTelegramPublicationsJob::dispatch($advertisement->id);

        return $advertisement;
    }

    /**
     * بازگرداندن یک آگهی suspended به published — جفت متقارن suspend().
     *
     * Phase 17C-1 — the resulting Telegram broadcast event is now the
     * type-agnostic 'restored' (previously 'traveler_restored', which was
     * misleading once publishModeratorEvent() stopped being traveler-only
     * — see that method's docblock).
     */
    public function restore(User $actor, Advertisement $advertisement): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('restore', $advertisement);

        if (! $advertisement->isSuspended()) {
            throw new RuntimeException('Only a suspended advertisement can be restored.');
        }

        // Phase 12B-2: recomputed fresh from now() — an ad could have sat
        // suspended long enough that its previously-stored expires_at (from
        // whenever it was originally published/approved) is stale or
        // already in the past; restore() deliberately does not touch
        // published_at (kept exactly as before, unlike approve()), so now()
        // — the actual moment of restoration — is the correct fallback
        // starting point here, not the original published_at.
        $advertisement = $this->transitionAsModerator($actor, $advertisement, 'advertisement.restored', [
            'status' => Advertisement::STATUS_PUBLISHED,
            'rejection_reason' => null,
            'expires_at' => $this->calculateExpiresAt($advertisement, now()),
        ], function (Advertisement $locked): void {
            if (! $locked->isSuspended()) {
                throw new RuntimeException('Only a suspended advertisement can be restored.');
            }
        });

        $this->publishModeratorEvent($advertisement, 'restored');

        return $advertisement;
    }

    /**
     * پایان چرخه حیات یک آگهی. از هر وضعیتی به‌جز pending_review (که
     * هنوز هیچ تصمیمی برایش گرفته نشده — باید approve/reject شود، نه
     * archive) و به‌جز archived (از قبل Archive شده) مجاز است.
     */
    public function archive(User $actor, Advertisement $advertisement): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('archive', $advertisement);

        if ($advertisement->isPendingReview()) {
            throw new RuntimeException('A pending_review advertisement must be approved or rejected before it can be archived.');
        }

        if ($advertisement->isArchived()) {
            throw new RuntimeException('Advertisement is already archived.');
        }

        $advertisement = $this->transitionAsModerator($actor, $advertisement, 'advertisement.archived', [
            'status' => Advertisement::STATUS_ARCHIVED,
        ], function (Advertisement $locked): void {
            if ($locked->isPendingReview()) {
                throw new RuntimeException('A pending_review advertisement must be approved or rejected before it can be archived.');
            }

            if ($locked->isArchived()) {
                throw new RuntimeException('Advertisement is already archived.');
            }
        });

        // Phase 16F-A: archive() is reachable from published (and from
        // suspended, already retracted by suspend() above — the job is a
        // safe no-op for a second dispatch since its own query only ever
        // acts on still-`sent` rows) — dispatched unconditionally, same
        // reasoning as reject() above.
        RetractAdvertisementTelegramPublicationsJob::dispatch($advertisement->id);

        return $advertisement;
    }

    /**
     * Admin-facing "Delete" operation.
     *
     * Product decision: the Admin UI presents this as "Delete", but the
     * database record is preserved as archived so audit history, moderation
     * history, and Telegram publication history remain traceable.
     *
     * Unlike archive(), this operation is intentionally allowed from
     * pending_review too, because an Admin must be able to remove any
     * advertisement directly from the management screen without first
     * approving/rejecting it.
     *
     * No owner notification is dispatched here. Any still-sent Telegram
     * publication is retracted after the transaction commits.
     */
    public function removeByModerator(User $actor, Advertisement $advertisement): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('archive', $advertisement);

        $advertisement = DB::transaction(function () use ($actor, $advertisement) {
            $locked = Advertisement::query()
                ->whereKey($advertisement->id)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                throw new RuntimeException('Advertisement no longer exists.');
            }

            $before = [
                'status' => $locked->status,
                'deleted_at' => $locked->deleted_at,
            ];

            $this->auditLog->log(
                $actor,
                'advertisement.removed_by_moderator',
                Advertisement::class,
                $locked->id,
                $before,
                [
                    'soft_deleted' => true,
                ],
            );

            $locked->delete();

            return $locked;
        });

        RetractAdvertisementTelegramPublicationsJob::dispatch($advertisement->id);

        return $advertisement;
    }

    /**
     * Phase 17D — manual, staff-triggered Telegram retraction/retry,
     * cleanup-only. Unlike every other RetractAdvertisementTelegramPublicationsJob
     * call site in this class, this one is not gated behind any Website
     * status transition at all — it is a direct action an authorized staff
     * member takes on an already-inactive advertisement. Two independent
     * eligibility checks, deliberately kept separate:
     *
     * 1. "Is the actor allowed to do this to this advertisement at all" —
     *    AdvertisementPolicy::retractTelegramPublication(), which itself
     *    refuses a still-published advertisement (see that method's
     *    docblock for the explicit product decision behind this). Enforced
     *    via Gate::authorize() here, exactly like every other ability in
     *    this class — never only in the admin view.
     * 2. "Is there actually anything to retract" — a plain existence check
     *    against AdvertisementTelegramPublication rather than a Policy
     *    concern (an inactive advertisement with zero still-`sent` rows is
     *    not an authorization failure, just nothing to do). No audit entry
     *    is written and RetractAdvertisementTelegramPublicationsJob is
     *    never dispatched when this is false — mirrors
     *    expireDueForSystemSweep()'s "safe no-op, not an exception" shape
     *    for the identical reason: a stale button click (the underlying
     *    state already changed since the page was rendered) must never
     *    produce a false audit trail entry claiming a retraction was
     *    requested when nothing was actually eligible.
     *
     * Reuses the exact same job every automatic path already uses — no new
     * job, no new status, no new column. Idempotent by construction,
     * inherited entirely from that job's own still-`sent`-only query and
     * ShouldBeUnique dedup: a repeated click, including one that races
     * another staff member's click on the same advertisement, either finds
     * rows left to act on (safe to reprocess) or finds none (this method's
     * own existence check already returns false, so the second call never
     * even reaches the dispatch).
     *
     * @return bool true if a retraction was actually requested (audited +
     *              dispatched), false if there was nothing eligible.
     */
    public function retractTelegramPublicationsManually(User $actor, Advertisement $advertisement): bool
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('retractTelegramPublication', $advertisement);

        $hasSentPublication = AdvertisementTelegramPublication::query()
            ->where('advertisement_id', $advertisement->id)
            ->where('status', AdvertisementTelegramPublication::STATUS_SENT)
            ->exists();

        if (! $hasSentPublication) {
            return false;
        }

        $this->auditLog->log($actor, 'advertisement.telegram_retraction_requested', Advertisement::class, $advertisement->id, null, null);

        RetractAdvertisementTelegramPublicationsJob::dispatch($advertisement->id);

        return true;
    }

    /**
     * Phase 16D — narrow, owner-only withdrawal path. Deliberately separate
     * from archive() above (staff-only, canModerate()-gated, unchanged by
     * this Phase): reachable only by the advertisement's own owner
     * (AdvertisementPolicy::cancel()), from pending_review or published
     * only — the two states a listing is still "alive" from its owner's
     * own perspective; suspended/rejected/expired/already-archived are all
     * either already outside the owner's control or already terminal, and
     * are rejected here rather than silently no-op'd. Lands on the exact
     * same STATUS_ARCHIVED terminal state archive() already uses — no
     * hard delete, no new status value, no migration — so Website, API,
     * and Telegram (Phase 16D) may all reuse this one dedicated operation
     * without archive()'s own staff semantics ever changing.
     *
     * Never touches approved_by/approved_at (unlike transitionAsModerator(),
     * which every staff-driven transition in this class reuses) — those
     * columns already carry the documented meaning "last moderator action"
     * (see transitionAsModerator()'s own docblock), and a self-service
     * owner cancellation is not one; mirrors
     * TravelerVerificationService::cancel()'s identical choice to only
     * stamp its own reviewed_by/reviewed_at columns for a staff-initiated
     * cancel, never an owner-initiated one.
     *
     * Row-locked inside its own transaction (re-reads the current status
     * fresh before checking eligibility) so a genuine concurrent/duplicate
     * cancellation attempt — including a retried Telegram update already
     * deduped upstream, or a plain double-tap — safely re-checks against
     * the now-possibly-already-archived row and throws instead of a silent
     * double-transition or a duplicate audit entry.
     *
     * @throws AuthorizationException when the actor is inactive, not the
     *         owner, or otherwise fails canManageListings()
     * @throws RuntimeException when the advertisement is no longer in a
     *         cancellable state (pending_review or published)
     */
    public function cancelByOwner(User $actor, Advertisement $advertisement): Advertisement
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('cancel', $advertisement);

        $advertisement = DB::transaction(function () use ($actor, $advertisement) {
            $locked = Advertisement::query()->whereKey($advertisement->id)->lockForUpdate()->first();

            if (! $locked || (! $locked->isPendingReview() && ! $locked->isPublished())) {
                throw new RuntimeException('Only a pending_review or published advertisement can be cancelled by its owner.');
            }

            $before = $locked->only(['status']);

            $locked->forceFill(['status' => Advertisement::STATUS_ARCHIVED])->save();

            $after = $locked->only(['status']);

            $this->auditLog->log($actor, 'advertisement.cancelled_by_owner', Advertisement::class, $locked->id, $before, $after);

            return $locked;
        });

        // Phase 16F-A: owner cancellation is one of the covered
        // deactivation paths — dispatched unconditionally after commit
        // (this method's own transaction has already returned above), same
        // reasoning as reject()/archive().
        RetractAdvertisementTelegramPublicationsJob::dispatch($advertisement->id);

        return $advertisement;
    }

    /**
     * Phase 12A — the only path an unattended scheduled sweep (see
     * App\Console\Commands\ExpireAdvertisementsCommand) is ever allowed to
     * transition a published Advertisement to expired through. Deliberately
     * separate from transitionAsModerator(): that helper assumes a real
     * human $actor and stamps approved_by/approved_at, which would
     * misrepresent an unattended sweep as a moderator decision — this
     * method takes no $actor at all, on purpose, rather than inventing a
     * synthetic Staff/Admin one. There is no Gate::authorize() call here
     * for the same reason: authorization exists to decide whether a human
     * is allowed to make a choice, and no human is making one.
     *
     * Legality and concurrency are both enforced by re-reading the row
     * fresh under `lockForUpdate()` inside the transaction and re-checking
     * Advertisement::isDueForExpiration() (which itself requires
     * isPublished() — the only legal source status) against that locked
     * copy, never against the $advertisement instance the caller passed
     * in. This mirrors App\Services\Telegram\TelegramLinkService::
     * consumeLinkToken()'s exact lock-then-recheck pattern. If two sweep
     * invocations (an overlapping scheduled run, or a manual run racing
     * the scheduled one) reach the same row at nearly the same instant,
     * only the first to acquire the lock transitions it and writes the
     * audit log; the second, once it acquires the lock in turn, reads a
     * row that is already `expired` (no longer published), fails
     * isDueForExpiration() again, and returns null — no duplicate
     * transition, no duplicate audit entry. The same mechanism makes a
     * second sequential call (or a second full run of the sweep command)
     * against an already-expired row equally safe.
     *
     * Returns null rather than throwing when the row is no longer
     * eligible by the time the lock is acquired (including when it no
     * longer exists at all, e.g. soft-deleted between the caller's query
     * and this call) — for a sweep this is an expected "already handled,
     * nothing to do" outcome, not an error the caller needs to branch on.
     */
    public function expireDueForSystemSweep(Advertisement $advertisement): ?Advertisement
    {
        $result = DB::transaction(function () use ($advertisement) {
            $locked = Advertisement::query()->whereKey($advertisement->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isDueForExpiration()) {
                return null;
            }

            $before = $locked->only(['status']);

            $locked->forceFill(['status' => Advertisement::STATUS_EXPIRED])->save();

            $after = $locked->only(['status']);

            $this->auditLog->log(null, 'advertisement.auto_expired', Advertisement::class, $locked->id, $before, $after);

            return $locked;
        });

        // Phase 16F-A: automatic expiry is one of the covered deactivation
        // paths — only dispatched when a real transition actually happened
        // (null means the sweep found nothing eligible for this row, e.g. a
        // concurrent run already expired it — nothing new to retract).
        if ($result !== null) {
            RetractAdvertisementTelegramPublicationsJob::dispatch($result->id);
        }

        return $result;
    }

    /**
     * Phase 12B-3 — the only path App\Console\Commands\
     * BackfillAdvertisementExpirationCommand (a manually-invoked, never
     * scheduled, dry-run-by-default operator command) is ever allowed to
     * populate `expires_at` for an existing published Advertisement whose
     * `expires_at` is still null. System-only, exactly like
     * expireDueForSystemSweep() above: no $actor parameter, no
     * Gate::authorize() call, no synthetic Staff/Admin actor — this is a
     * one-time retroactive data-quality operation initiated by an
     * operator running a command, not a decision any human is being
     * authorized to make about a specific Advertisement. This method must
     * never be called from a Controller, Livewire component, API route,
     * or Telegram handler — every existing human-facing entry point
     * already gets `expires_at` populated going forward via create()/
     * approve()/restore()/update() (Slice 12B-2); this method exists
     * solely to catch up rows that predate that change.
     *
     * Eligibility is re-checked against a `lockForUpdate()`-locked, freshly
     * re-read copy of the row — never against the $advertisement instance
     * the caller's own (unlocked) query passed in — mirroring
     * expireDueForSystemSweep()'s identical lock-then-recheck pattern:
     * - `! $locked`: the row no longer exists in an unscoped query, e.g.
     *   soft-deleted between the caller's chunked query and this call —
     *   returns null, never touched.
     * - `! $locked->isPublished()`: the row's status changed (e.g. an
     *   owner edited it, a moderator suspended it) since the caller's
     *   query — returns null, never touched.
     * - `$locked->expires_at !== null`: some other write — a real
     *   approve()/restore()/update() call happening concurrently, or
     *   another concurrent run of this very backfill — already populated
     *   it first. Returns null without ever overwriting that value. This
     *   is what makes the command safe to run repeatedly (idempotent) and
     *   safe to (accidentally) run twice at once.
     *
     * Uses $locked->published_at as the calculation's reference point
     * (falling back to now() only if published_at is somehow also null),
     * not now() — this is a *backfill*, retroactively computing what
     * expires_at would have been had this logic existed when the row was
     * originally published, not granting every legacy listing a fresh
     * duration window measured from today. A calculated result that is
     * already in the past is persisted exactly as calculated (Phase 12A's
     * scheduled sweep, entirely unrelated to this method, will expire it
     * on its own next run) — this method never touches `status` itself.
     *
     * Returns null (never throws) whenever nothing was written, whether
     * because the row was no longer eligible or because
     * calculateExpiresAt() itself returned null (unsupported type, or a
     * traveler with no travel_date to derive anything from) — the caller
     * cannot distinguish these two null-outcomes from this method's return
     * value alone by design; App\Console\Commands\
     * BackfillAdvertisementExpirationCommand re-derives which case
     * occurred itself (see that class) purely for reporting purposes, not
     * because this method's contract requires it to.
     */
    public function backfillExpiresAtForSystemSweep(Advertisement $advertisement): ?Advertisement
    {
        return DB::transaction(function () use ($advertisement) {
            $locked = Advertisement::query()->whereKey($advertisement->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isPublished() || $locked->expires_at !== null) {
                return null;
            }

            $calculated = $this->calculateExpiresAt($locked, $locked->published_at ?? now());

            if ($calculated === null) {
                return null;
            }

            $locked->forceFill(['expires_at' => $calculated])->save();

            $this->auditLog->log(
                null,
                'advertisement.expires_at_backfilled',
                Advertisement::class,
                $locked->id,
                ['expires_at' => null],
                ['expires_at' => $calculated->toJSON()],
            );

            return $locked;
        });
    }

    /**
     * Phase 12B-1 — pure calculation only. Given an Advertisement's type
     * and travel_date, returns the expires_at value a later, separately
     * approved Slice (12B-2) will actually persist at create()/approve()/
     * restore()/update() time. This method does not save anything, does
     * not mutate $advertisement, does not touch status, does not
     * publish/dispatch/notify anything, and — as of this Slice — is not
     * called from any create/update/approve/restore/Telegram/Controller/
     * Livewire/Command code path. It exists in isolation so its rules can
     * be reviewed and tested before any real Advertisement is affected by
     * them.
     *
     * No actor/authorization parameter exists here, on purpose: this is a
     * system calculation, not a decision a human is authorized to make —
     * the same reasoning already documented on expireDueForSystemSweep()
     * above applies here too. Whether a caller is authorized to
     * create/update/approve/restore an Advertisement at all is entirely
     * the calling boundary's responsibility (Gate::authorize() inside
     * those methods), never this one's — this method has no opinion on
     * who is allowed to trigger it, only on what date results from a given
     * type + travel_date + reference point.
     *
     * Rules (deliberately asymmetric between traveler and cargo/companion —
     * a traveler advertisement with no travel_date has nothing at all to
     * derive an expiration from and returns null; cargo/companion fall
     * back to a fixed configured duration instead):
     * - traveler: requires travel_date. Null/missing → null (no fallback).
     *   Present → end of the calendar day immediately after travel_date,
     *   mirroring TravelerVerification::isDueForExpiration()'s identical
     *   "active through the day after, due starting the day after that"
     *   grace-day boundary for the same underlying concept.
     * - cargo / companion: travel_date, when present, uses the exact same
     *   grace-day rule as traveler (it is the same column with the same
     *   "date of the underlying trip/delivery" meaning for every type —
     *   see the Phase 12B analysis for why no type-specific date field
     *   exists to justify treating these two differently from traveler
     *   here). When travel_date is absent, falls back to
     *   $referenceDate (or now(), if omitted) plus
     *   config('koolbar.advertisements.default_listing_duration_days').
     * - any other/unsupported type: null — never silently applies an
     *   unrelated rule.
     *
     * $referenceDate is the fallback branch's starting point, explicit
     * rather than always reading now() directly, so this method is
     * deterministic and directly testable without depending on wall-clock
     * time; a real Slice 12B-2 call site would pass its own natural
     * "moment of publish" (e.g. $advertisement->published_at ?? now()).
     *
     * Every date is converted via CarbonImmutable::instance() before any
     * arithmetic — never mutated in place — because Eloquent's `date` cast
     * hands back a mutable Illuminate\Support\Carbon instance, and an
     * in-place ->addDay() on it would silently corrupt the model's own
     * travel_date attribute for the rest of the request.
     */
    public function calculateExpiresAt(Advertisement $advertisement, ?CarbonInterface $referenceDate = null): ?CarbonImmutable
    {
        return match ($advertisement->type) {
            Advertisement::TYPE_TRAVELER => $this->expirationFromTravelDate($advertisement->travel_date),
            Advertisement::TYPE_CARGO, Advertisement::TYPE_COMPANION => $this->expirationFromTravelDate($advertisement->travel_date)
                ?? $this->fallbackListingExpiration($referenceDate),
            default => null,
        };
    }

    private function expirationFromTravelDate(?CarbonInterface $travelDate): ?CarbonImmutable
    {
        if ($travelDate === null) {
            return null;
        }

        return CarbonImmutable::instance($travelDate)->addDay()->endOfDay();
    }

    private function fallbackListingExpiration(?CarbonInterface $referenceDate): CarbonImmutable
    {
        $start = $referenceDate !== null ? CarbonImmutable::instance($referenceDate) : CarbonImmutable::now();

        $days = (int) config('koolbar.advertisements.default_listing_duration_days', 30);

        return $start->addDays($days);
    }

    /**
     * Phase 12B-2 — used only by update()'s conditional recompute, to
     * avoid a second write when the recalculated value is identical to
     * what is already stored (both null counts as identical too).
     */
    private function isSameInstant(?CarbonInterface $a, ?CarbonInterface $b): bool
    {
        if ($a === null || $b === null) {
            return $a === null && $b === null;
        }

        return $a->equalTo($b);
    }

    /**
     * هسته مشترک همه اقدامات مدیریتی: forceFill + Audit در یک Transaction.
     * approved_by/approved_at طبق تصمیم صریح («با استفاده از Schema
     * موجود تا حد امکان») برای «آخرین اقدام مدیریتی» بازاستفاده می‌شوند
     * (نه صرفاً «تأیید») — این پروژه ستون جدیدی مثل moderated_by اضافه
     * نکرده؛ رجوع به گزارش پایانی این Slice برای این تصمیم و محدودیت
     * شناخته‌شده آن (نام ستون‌ها همچنان «approved» باقی می‌ماند حتی برای
     * reject/suspend/restore/archive).
     *
     * Phase 20 hardening (مورد 11.1) — قبلاً پیش‌شرط هر اقدام (مثلاً
     * isPendingReview() در approve()) فقط یک‌بار، روی نسخه Unlocked
     * $advertisement که Caller از قبل در اختیار داشت، بررسی می‌شد و این
     * متد بدون هیچ Lock/Re-check دیگری مستقیم می‌نوشت. دو تصمیم مدیریتی
     * هم‌زمان روی همان ردیف (مثلاً یک Staff از پنل وب approve و هم‌زمان
     * Staff دیگری از تلگرام reject) هر دو می‌توانستند از پیش‌شرط عبور
     * کنند و دومی بی‌سروصدا نتیجه اولی را Overwrite کند (Audit Log هم
     * ناهم‌خوان می‌شد). اکنون این متد ردیف را با lockForUpdate() تازه
     * می‌خواند و $preconditionCheck (همان شرطی که Caller از قبل بیرون
     * از Transaction بررسی کرده) را دوباره روی نسخه Locked اجرا می‌کند —
     * دقیقاً همان الگوی موجود در cancelByOwner()/expireDueForSystemSweep()
     * در همین کلاس. Caller دومی که در صف Lock منتظر مانده، بعد از commit
     * اولی، همان RuntimeException آشنا را می‌گیرد (نه یک نوشتن خاموش).
     */
    private function transitionAsModerator(User $actor, Advertisement $advertisement, string $action, array $attributes, \Closure $preconditionCheck): Advertisement
    {
        return DB::transaction(function () use ($actor, $advertisement, $action, $attributes, $preconditionCheck) {
            $locked = Advertisement::query()->whereKey($advertisement->id)->lockForUpdate()->first();

            if (! $locked) {
                throw new RuntimeException('Advertisement no longer exists.');
            }

            $preconditionCheck($locked);

            $trackedKeys = array_merge(array_keys($attributes), ['approved_by', 'approved_at']);
            $before = $locked->only($trackedKeys);

            $locked->forceFill($attributes + [
                'approved_by' => $actor->id,
                'approved_at' => now(),
            ])->save();

            $after = $locked->only($trackedKeys);

            $this->auditLog->log($actor, $action, Advertisement::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * Phase 2 Slice 11E-2 — called only from approve()/restore(), never
     * from transitionAsModerator() itself (reject/suspend/archive must
     * stay entirely unaffected). Deliberately called *after*
     * transitionAsModerator()'s own DB::transaction() has already
     * returned (i.e. already committed), so this dispatch is inherently
     * post-commit without needing to touch that shared transaction
     * boundary; PublishAdvertisementToTelegramJob's ShouldQueueAfterCommit
     * is a no-op safety net here, not the mechanism doing the work (unlike
     * in create(), where the dispatch happens *inside* the transaction).
     *
     * Phase 17C-1 — no longer gated on type === TRAVELER (renamed from
     * publishTravelerModeratorEvent() to reflect that). The gate was
     * harmless for approve() (cargo/companion can never reach it — they
     * never enter pending_review, see create()) but was silently wrong for
     * restore(): suspend() has no type restriction, so a published
     * cargo/companion ad could be suspended (retracted from Telegram via
     * RetractAdvertisementTelegramPublicationsJob) and then restored on the
     * Website without ever being re-published — a permanent, unintended
     * loss of its Telegram presence. Removing the gate changes zero
     * observed behavior for approve() and fixes restore() for every type.
     * The isPublished() check is kept as an explicit guard so a future
     * change to approve()/restore() can never silently start publishing a
     * non-published outcome.
     */
    private function publishModeratorEvent(Advertisement $advertisement, string $event): void
    {
        if (! $advertisement->isPublished()) {
            return;
        }

        $this->publisher->publishIfEnabled($advertisement, $event);
    }

    private function isRestrictedIranCanadaRoute(mixed $originCountry, mixed $destinationCountry): bool
    {
        $origin = strtoupper(trim((string) $originCountry));
        $destination = strtoupper(trim((string) $destinationCountry));

        return ($origin === 'IR' && $destination === 'CA')
            || ($origin === 'CA' && $destination === 'IR');
    }

    private function onlyMaterialFields(array $data): array
    {
        return array_intersect_key($data, array_flip(Advertisement::MATERIAL_FIELDS));
    }

    /**
     * Kolehchi traveler-review — document-completeness gate. Deliberately
     * a no-op whenever the linked TravelerVerification's document_status
     * is still NULL (no linked verification at all, or one that predates
     * this feature / was never touched by the admin document-request
     * workflow) — see the migration docblock on traveler_verifications for
     * why this is what keeps every pre-existing approve()-on-a-traveler-ad
     * test passing unmodified. Once an admin has actually started that
     * workflow for this specific advertisement (App\Services\
     * TravelerVerificationDocumentService::requestDocuments()/
     * ensureVerificationForAdvertisement(), which are the only paths that
     * ever set an initial non-null document_status), this becomes a real,
     * unconditional precondition: all 4 required documents must be on
     * file, or this advertisement cannot be approved/published, no matter
     * who calls approve() or from where — Website, API, or Telegram all
     * pass through this exact same method.
     */
    private function ensureTravelerDocumentReviewComplete(Advertisement $advertisement): void
    {
        $verification = TravelerVerification::query()
            ->where('advertisement_id', $advertisement->id)
            ->latest('id')
            ->first();

        if (! $verification || $verification->document_status === null) {
            return;
        }

        if (! $verification->hasAllRequiredDocuments()) {
            throw new RuntimeException('All 4 required traveler documents (identity card 1, identity card 2, passport bio page, confirmed ticket) must be uploaded and on file before this advertisement can be approved.');
        }
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot manage advertisements.');
        }
    }
}