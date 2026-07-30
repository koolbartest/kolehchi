<?php

namespace App\Services;

use App\Enums\ReportCategory;
use App\Enums\ReportStatus;
use App\Exceptions\Report\ReportException;
use App\Models\Report;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

/**
 * Phase 15B-A — Report domain foundation. `submit()` is the sole write path
 * this Phase builds — no resolve()/dismiss() staff transition exists yet
 * (Phase 15B-C). Follows the exact same architecture as
 * ContactRequestService/InteractionService: an explicit $actor (never
 * Auth::user() implicitly, so any future non-web caller — API, Telegram —
 * can use it identically), Gate::forUser($actor)->authorize(...) invoked
 * *inside this Service* (not left to the caller — approved requirement, so
 * a Web/Telegram/API caller can never bypass authorization by calling this
 * Service directly), and a DB::transaction that re-reads and locks the
 * target row itself before writing anything.
 *
 * guardActorIsActive() independently duplicates the isActive() check
 * ReportPolicy::submit() already makes, for the same documented reason
 * every other *Service class in this project does: AppServiceProvider's
 * Gate::before bypasses every ability string not in its
 * $selfActionSensitiveAbilities exclusion list for owner/super_admin —
 * 'submit' is not in that list, so without this independent guard a
 * banned/suspended owner/super_admin could still submit a report through
 * that global bypass alone.
 *
 * `submit()` accepts $category as a typed App\Enums\ReportCategory
 * parameter rather than a raw string — the PHP type system alone
 * guarantees validity, so no runtime category validation exists anywhere
 * here (mirrors how InteractionStatus::Active is passed directly rather
 * than validated). $explanation is free text and is validated (nullable,
 * max 2000) before the row is ever locked, mirroring
 * InteractionService::dispute()'s exact inline Validator::make idiom.
 *
 * No phone, Telegram username, released contact detail, or identity
 * document is ever read or written by this class.
 *
 * Phase 15B-C — adds the staff moderation lifecycle: markUnderReview(),
 * resolve(), dismiss(). Each independently re-checks
 * Gate::forUser($actor)->authorize(...) inside this Service (same approved
 * requirement as submit() — a Web/Telegram/API caller can never bypass
 * moderation authorization by calling this Service directly), then
 * DB::transaction + lockForUpdate() re-reads the row fresh before writing,
 * exactly like every other transition method in this project.
 * resolve()/dismiss() share a private transitionAsStaff() helper — mirrors
 * TravelerVerificationService::transitionAsStaff()'s identical shape —
 * accepting `open` OR `under_review` as the valid source state and
 * rejecting an already-terminal (resolved/dismissed) report with
 * 'not_actionable', so a resolved/dismissed report can never transition
 * again through either method. $resolutionNotes is optional and is
 * expected to already be validated by the caller (the Livewire review
 * component, nullable/max:1000) — mirrors
 * TravelerVerificationService::reject()'s exact staff-authored-reason
 * convention, not submit()'s own participant-authored validate-inside-the-
 * Service convention, since the caller here is always trusted staff.
 *
 * Audit metadata for these three methods deliberately never includes
 * $resolutionNotes (or the report's own reporter-authored category/
 * explanation) — an explicit, approved requirement for this domain,
 * distinct from InteractionService::resolveDisputeAsCompleted()'s own
 * precedent of including resolution_reason in its audit entry. Only
 * status/resolved_by/resolved_at (safe identifiers and timestamps) are
 * ever recorded.
 */
class ReportService
{
    public function __construct(private readonly AuditLogService $auditLog)
    {
    }

    /**
     * @throws AuthorizationException when the actor is inactive or has no
     *         standing to report $target (self-report; an Advertisement
     *         they cannot legitimately view; an Interaction they are not a
     *         participant of)
     * @throws ReportException with reason 'explanation_invalid' when
     *         $explanation fails validation, 'reportable_not_found' when
     *         the target no longer exists by the time the lock was
     *         acquired, or 'duplicate_open_report' when this reporter
     *         already has an open/under_review report against this exact
     *         target
     */
    public function submit(User $reporter, Model $target, ReportCategory $category, ?string $explanation = null): Report
    {
        $this->guardActorIsActive($reporter);

        Gate::forUser($reporter)->authorize('submit', [Report::class, $target]);

        $validator = Validator::make(
            ['explanation' => $explanation],
            ['explanation' => ['nullable', 'string', 'max:2000']],
        );

        if ($validator->fails()) {
            throw new ReportException('explanation_invalid');
        }

        return DB::transaction(function () use ($reporter, $target, $category, $explanation) {
            $targetClass = get_class($target);
            $lockedTarget = $targetClass::query()->whereKey($target->getKey())->lockForUpdate()->first();

            if (! $lockedTarget) {
                throw new ReportException('reportable_not_found');
            }

            $reportableType = $lockedTarget->getMorphClass();

            $duplicateOpenExists = Report::query()
                ->where('reporter_id', $reporter->id)
                ->where('reportable_type', $reportableType)
                ->where('reportable_id', $lockedTarget->getKey())
                ->whereIn('status', [ReportStatus::Open->value, ReportStatus::UnderReview->value])
                ->exists();

            if ($duplicateOpenExists) {
                throw new ReportException('duplicate_open_report');
            }

            $report = new Report();
            $report->forceFill([
                'reporter_id' => $reporter->id,
                'reportable_type' => $reportableType,
                'reportable_id' => $lockedTarget->getKey(),
                'category' => $category,
                'explanation' => $explanation,
                'status' => ReportStatus::Open,
            ]);
            $report->save();

            $this->auditLog->log(
                $reporter,
                'report.submitted',
                Report::class,
                $report->id,
                null,
                [
                    'reportable_type' => $report->reportable_type,
                    'reportable_id' => $report->reportable_id,
                    'category' => $report->category->value,
                    'status' => $report->status->value,
                ],
            );

            return $report;
        });
    }

    /**
     * Staff-only. The sole path an `open` report may become `under_review`
     * through. Never applies to a report that is already `under_review` or
     * already terminal (resolved/dismissed) — both re-attempts throw
     * 'not_open' rather than silently succeeding.
     *
     * @throws AuthorizationException when the actor is inactive or lacks
     *         the `moderate-reports` permission (and is not owner/super_admin)
     * @throws ReportException with reason 'not_open' when the report is not
     *         currently `open`
     */
    public function markUnderReview(User $actor, Report $report): Report
    {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize('markUnderReview', $report);

        return DB::transaction(function () use ($actor, $report) {
            $locked = Report::query()->whereKey($report->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->isOpen()) {
                throw new ReportException('not_open');
            }

            $before = $locked->only(['status']);

            $locked->forceFill(['status' => ReportStatus::UnderReview]);
            $locked->save();

            $after = $locked->only(['status']);

            $this->auditLog->log($actor, 'report.under_review', Report::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    /**
     * Staff-only. Resolves an `open` or `under_review` report — see
     * transitionAsStaff() for the full shared contract (terminal,
     * non-repeatable, $resolutionNotes pre-validated by the caller, never
     * audited).
     *
     * @throws AuthorizationException when the actor is inactive or lacks
     *         the `moderate-reports` permission
     * @throws ReportException with reason 'not_actionable' when the report
     *         is already `resolved` or `dismissed`
     */
    public function resolve(User $actor, Report $report, ?string $resolutionNotes = null): Report
    {
        return $this->transitionAsStaff($actor, $report, ReportStatus::Resolved, 'resolve', 'report.resolved', $resolutionNotes);
    }

    /**
     * Staff-only. Dismisses an `open` or `under_review` report — see
     * transitionAsStaff() for the full shared contract.
     *
     * @throws AuthorizationException when the actor is inactive or lacks
     *         the `moderate-reports` permission
     * @throws ReportException with reason 'not_actionable' when the report
     *         is already `resolved` or `dismissed`
     */
    public function dismiss(User $actor, Report $report, ?string $resolutionNotes = null): Report
    {
        return $this->transitionAsStaff($actor, $report, ReportStatus::Dismissed, 'dismiss', 'report.dismissed', $resolutionNotes);
    }

    /**
     * Shared core of resolve()/dismiss() — re-reads and locks the target row
     * itself (lockForUpdate()) inside the transaction, never trusting the
     * caller-supplied $report instance, and re-checks the row is still
     * `open` or `under_review` before writing anything — the same
     * lock-then-recheck idiom every other transition method in this project
     * uses. Never writes or audits $resolutionNotes' sibling fields
     * (category/explanation) — only status/resolved_by/resolved_at change.
     */
    private function transitionAsStaff(
        User $actor,
        Report $report,
        ReportStatus $outcome,
        string $ability,
        string $auditAction,
        ?string $resolutionNotes,
    ): Report {
        $this->guardActorIsActive($actor);

        Gate::forUser($actor)->authorize($ability, $report);

        return DB::transaction(function () use ($actor, $report, $outcome, $auditAction, $resolutionNotes) {
            $locked = Report::query()->whereKey($report->id)->lockForUpdate()->first();

            if (! $locked || (! $locked->isOpen() && ! $locked->isUnderReview())) {
                throw new ReportException('not_actionable');
            }

            $before = $locked->only(['status']);

            $locked->forceFill([
                'status' => $outcome,
                'resolved_by' => $actor->id,
                'resolved_at' => now(),
                'resolution_notes' => $resolutionNotes,
            ]);
            $locked->save();

            $after = $locked->only(['status', 'resolved_by', 'resolved_at']);

            $this->auditLog->log($actor, $auditAction, Report::class, $locked->id, $before, $after);

            return $locked;
        });
    }

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot submit a report.');
        }
    }
}
