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

    private function guardActorIsActive(User $actor): void
    {
        if (! $actor->isActive()) {
            throw new AuthorizationException('Suspended or banned users cannot submit a report.');
        }
    }
}
