<?php

namespace App\Http\Livewire\Admin;

use App\Enums\InteractionStatus;
use App\Models\Interaction;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Phase 14D — reviewer-only queue of disputed Interactions. Mirrors
 * TravelerVerificationModeration's architecture exactly: mount()
 * authorizes on the same class-level ability
 * (InteractionPolicy::viewDisputes()) that the admin sidebar nav-link
 * visibility check and InteractionDisputeReview's own mount() both use —
 * this is what keeps a participant, who could otherwise pass an
 * instance-level `view` on their own Interaction, out of this reviewer
 * surface entirely.
 *
 * The query is hard-scoped to status=disputed only — unlike
 * TravelerVerificationModeration's filterable multi-status browser, this
 * queue has no status dropdown: a resolved dispute's status is no longer
 * `disputed`, so it leaves this list the instant
 * InteractionService::resolveDisputeAsCompleted()/resolveDisputeAsCancelled()
 * commits, with no separate refresh/filter step needed.
 *
 * No mutating action lives on this page — resolving lives on
 * InteractionDisputeReview, where the full record context is visible
 * before a reviewer decides, matching TravelerVerificationModeration/
 * Review's identical list/detail split. Deliberately does NOT `use
 * BlocksDuringMaintenance` (unlike TravelerVerificationModeration): the
 * initial GET page load is already blocked for every non-owner/
 * super_admin actor by the global App\Http\Middleware\CheckMaintenanceMode
 * middleware with no trait needed, and this page has no mutating action
 * at all to additionally guard — only read-only pagination, which stays
 * available on an already-open page like every other list page in this
 * project (see InteractionDisputeReview's docblock for the fuller
 * rationale, which does need the inline per-action guard it has).
 *
 * Eager-loads only contactRequest.advertisement:id,title, owner:id,name,
 * requester:id,name — the exact same privacy-safe selection
 * MyInteractions (Phase 14C) already uses. No phone/telegram_username is
 * ever read here — Interaction has no such column at all.
 */
class InteractionDisputeModeration extends Component
{
    use WithPagination;

    public function mount(): void
    {
        Gate::authorize('viewDisputes', Interaction::class);
    }

    public function render()
    {
        $interactions = Interaction::query()
            ->where('status', InteractionStatus::Disputed)
            ->with([
                'contactRequest.advertisement:id,title',
                'owner:id,name',
                'requester:id,name',
            ])
            ->latest('disputed_at')
            ->paginate(15);

        return view('livewire.admin.interaction-dispute-moderation', ['interactions' => $interactions])
            ->layout('layouts.admin');
    }
}
