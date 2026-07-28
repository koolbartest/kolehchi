<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 14D — forward-only, additive columns for staff dispute resolution.
 * Deliberately separate from `dispute_reason` (the Phase 14B migration's
 * participant-submitted complaint, captured at dispute time) — these three
 * columns instead record the staff verdict: who resolved the dispute, when,
 * and their stated rationale. All three are nullable with no default, so
 * every existing row (including any currently `disputed`) is simply NULL
 * across all three until resolved — no backfill needed.
 *
 * `resolved_by` uses `nullOnDelete()`, not `restrictOnDelete()` like
 * `interactions.owner_id`/`requester_id`/`contact_request_id` — this
 * mirrors `traveler_verifications.reviewed_by`'s exact precedent: the
 * resolving staff member is incidental metadata about who acted, not a
 * core participant the row cannot exist without, so the resolved
 * Interaction must remain valid if that staff account is later deleted.
 *
 * No new InteractionStatus enum value is introduced — resolution reuses
 * the existing `completed`/`cancelled` statuses (owner-approved decision).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interactions', function (Blueprint $table) {
            $table->foreignId('resolved_by')->nullable()->after('cancelled_at')->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable()->after('resolved_by');
            $table->text('resolution_reason')->nullable()->after('resolved_at');
        });
    }

    public function down(): void
    {
        Schema::table('interactions', function (Blueprint $table) {
            $table->dropForeign(['resolved_by']);
            $table->dropColumn(['resolved_by', 'resolved_at', 'resolution_reason']);
        });
    }
};
