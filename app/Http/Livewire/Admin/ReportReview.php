<?php

namespace App\Http\Livewire\Admin;

use App\Exceptions\Report\ReportException;
use App\Models\Report;
use App\Services\ReportService;
use App\Support\MaintenanceMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

/**
 * Phase 15B-C — single-report detail view and the only place any Report
 * moderation mutation happens in this UI. mount() authorizes on `viewAny`
 * (the class-level reviewer ability), not the instance-level `view`
 * ability — ReportPolicy::view() also grants the original reporter access
 * to their own submitted report, and this page is reviewer-only by
 * requirement, so the class-level check is what actually keeps a reporter
 * out (on top of the `admin.staff` route middleware, which is only a
 * coarse role filter — see routes/web.php), mirroring
 * TravelerVerificationReview/InteractionDisputeReview exactly.
 *
 * markUnderReview()/resolve()/dismiss() decide nothing about who may act or
 * which transition is valid — that is entirely ReportService's/
 * ReportPolicy's job. This Component only: (1) calls
 * MaintenanceMode::abortIfBlockingCurrentActor() as the very first line of
 * each action (deliberately does NOT `use BlocksDuringMaintenance` — the
 * initial GET page load is already blocked for every non-owner/super_admin
 * actor by the global App\Http\Middleware\CheckMaintenanceMode middleware,
 * and this page's only additional need is the inline per-action guard
 * every mutating admin action in this project already uses — matching
 * InteractionDisputeReview's identical precedent, not
 * TravelerVerificationReview's trait-based one); (2) validates
 * $resolutionNotes (nullable, max:1000 — mirrors
 * TravelerVerificationReview::reject()'s exact staff-authored-optional-
 * reason convention) in the component, not the Service, since the caller
 * here is always trusted staff; (3) delegates to ReportService, which
 * independently re-checks authorization and the transition rule; (4) maps
 * the two exceptions it can throw (AuthorizationException, ReportException)
 * to a safe, localized message, exactly like every other admin review page
 * in this project.
 *
 * Never reads or renders phone/telegram_username/identity documents/
 * released contact details anywhere in this class or its view — only
 * reporter:id,name, the polymorphic `reportable` target (rendered
 * type-safely by the view — see that view's own docblock), and
 * resolvedBy:id,name are ever eager-loaded.
 */
class ReportReview extends Component
{
    public Report $report;

    public string $resolutionNotes = '';

    public function mount(Report $report): void
    {
        Gate::authorize('viewAny', Report::class);

        $this->report = $report->load(['reporter:id,name', 'reportable', 'resolvedBy:id,name']);
    }

    public function markUnderReview(ReportService $reportService): void
    {
        MaintenanceMode::abortIfBlockingCurrentActor();

        try {
            $reportService->markUnderReview(Auth::user(), $this->report);
        } catch (AuthorizationException) {
            $this->addError('report_moderation', __('admin.report_not_authorized'));

            return;
        } catch (ReportException $e) {
            $this->addError('report_moderation', __('admin.report_'.$e->reason));

            return;
        }

        $this->refreshReport();
        session()->flash('report_moderation_status', 'under_review');
    }

    public function resolve(ReportService $reportService): void
    {
        $this->transitionReport($reportService, 'resolve', 'resolved');
    }

    public function dismiss(ReportService $reportService): void
    {
        $this->transitionReport($reportService, 'dismiss', 'dismissed');
    }

    /**
     * Named transitionReport(), not transition() — Livewire's own base
     * Component class reserves a public transition() method (framework
     * internal), so a private method of that exact name is rejected at
     * class-load time with "Access level to ...::transition() must be
     * public (as in class Livewire\Component)".
     */
    private function transitionReport(ReportService $reportService, string $serviceMethod, string $successStatusKey): void
    {
        $this->validate(['resolutionNotes' => ['nullable', 'string', 'max:1000']]);

        MaintenanceMode::abortIfBlockingCurrentActor();

        try {
            $reportService->{$serviceMethod}(Auth::user(), $this->report, $this->resolutionNotes ?: null);
        } catch (AuthorizationException) {
            $this->addError('report_moderation', __('admin.report_not_authorized'));

            return;
        } catch (ReportException $e) {
            $this->addError('report_moderation', __('admin.report_'.$e->reason));

            return;
        }

        $this->resolutionNotes = '';
        $this->refreshReport();
        session()->flash('report_moderation_status', $successStatusKey);
    }

    private function refreshReport(): void
    {
        $this->report = $this->report->fresh(['reporter:id,name', 'reportable', 'resolvedBy:id,name']);
    }

    public function render()
    {
        return view('livewire.admin.report-review')->layout('layouts.admin');
    }
}
