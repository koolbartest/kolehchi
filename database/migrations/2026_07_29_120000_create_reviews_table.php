<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 15C-A — Review domain foundation. A Review is created only against
 * a `completed` Interaction (App\Models\Interaction::isCompleted()) —
 * enforced at the application layer by the not-yet-built
 * App\Services\ReviewService::submit() (Phase 15C-B), never by a DB
 * constraint here, since "is this Interaction currently completed" is a
 * point-in-time check, not something a foreign key can express.
 *
 * `reviewer_id`/`reviewee_id` are always the Interaction's own
 * `owner_id`/`requester_id` pair in one order or the other — the submitting
 * participant and the other participant, respectively — never a third
 * party. Both use `restrictOnDelete()`, mirroring `interactions.owner_id`/
 * `requester_id`'s exact precedent: Review history must survive, and this
 * project never hard-deletes a User (SoftDeletes only).
 *
 * `interaction_id` also uses `restrictOnDelete()` for the same reason — a
 * Review's own parent Interaction must never disappear out from under it.
 * Deliberately no `unique()` on `interaction_id` alone (unlike
 * `interactions.contact_request_id`): a single Interaction has exactly two
 * participants, and each may independently submit their own Review of the
 * other, so up to two Review rows per Interaction are expected and valid.
 *
 * The composite unique constraint on (`interaction_id`, `reviewer_id`) is
 * what actually enforces "each participant may submit at most one review
 * per Interaction" at the database level — the same defense-in-depth
 * pairing (app-layer check + hard DB constraint) already used by
 * `user_blocks` (blocker_id, blocked_id) and `reports` (reporter_id,
 * reportable_type, reportable_id, status).
 *
 * `rating` is a plain `unsignedTinyInteger`, not a DB CHECK constraint —
 * this project has no precedent for DB-level CHECK constraints anywhere
 * (validity of bounded values is always enforced at the application layer,
 * e.g. `reports.category`/`interactions.status` are plain strings backed by
 * a PHP enum, not a DB enum or CHECK). The 1-5 range is validated by the
 * not-yet-built App\Services\ReviewService::submit() before any row is ever
 * written.
 *
 * `status` is a plain string (not a DB enum), following the exact same
 * lesson already recorded for `advertisements`/`traveler_verifications`/
 * `contact_requests`/`interactions`/`reports`: enum columns need
 * doctrine/dbal (not installed) to alter later. Validity is enforced at the
 * application layer via App\Enums\ReviewStatus. Only `visible` is ever
 * written by Phase 15C-A/B — `hidden` has no transition method anywhere
 * yet; that is explicitly deferred to Phase 15C-C (staff moderation).
 * Approved requirement: a Review is never permanently deleted through the
 * normal moderation flow — hidden is a visibility flag, not a soft-delete
 * marker, and no `deleted_at` column exists here.
 *
 * `hidden_by`/`hidden_at`/`hidden_reason` mirror `reports.resolved_by`/
 * `resolved_at`/`resolution_notes`'s exact shape and delete-behavior
 * precedent: `hidden_by` uses `nullOnDelete()` (incidental metadata about
 * which staff member acted, not a row the Review cannot exist without),
 * and `hidden_reason` is staff-authored context, never the reviewer's own
 * `body` — the two are never conflated.
 *
 * No phone, Telegram username, released contact detail, or identity
 * document is ever a column on this table — `body` is free text the
 * reviewer supplies about the completed Interaction, not contact
 * information, and is optional (approved requirement).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reviews', function (Blueprint $table) {
            $table->id();

            $table->foreignId('interaction_id')->constrained('interactions')->restrictOnDelete();
            $table->foreignId('reviewer_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewee_id')->constrained('users')->restrictOnDelete();

            $table->unsignedTinyInteger('rating');
            $table->text('body')->nullable();

            $table->string('status', 20)->default('visible');

            $table->foreignId('hidden_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('hidden_at')->nullable();
            $table->text('hidden_reason')->nullable();

            $table->timestamps();

            $table->unique(['interaction_id', 'reviewer_id']);

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reviews');
    }
};
