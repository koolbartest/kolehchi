<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 15B-A — Report domain foundation. Polymorphic target
 * (`reportable_type`/`reportable_id`) covering the three approved targets —
 * User, Advertisement, Interaction. Advertisement and Interaction targets
 * resolve via the explicit, enforced morph-map aliases registered in
 * App\Providers\AppServiceProvider, so `reportable_type` stores a short
 * alias for those two, never a raw class name. User targets are the one
 * exception: `User` is deliberately excluded from that morph map (see
 * AppServiceProvider's own docblock — including it would silently change
 * Laravel Sanctum's unrelated `personal_access_tokens.tokenable_type`
 * values too, since morph-class resolution is keyed on the target model's
 * class alone, not on which relation is asking), so a Report against a User
 * target stores the raw FQCN `App\Models\User` in `reportable_type` instead
 * of an alias — the standard Eloquent fallback for a class not present in
 * the map. No FK constraint exists or is possible on a polymorphic pair
 * (the target table varies by row) — this is also exactly what guarantees a
 * report can never be cascade-deleted when its target row is later removed;
 * App\Services\ReportService::submit() independently verifies the target
 * still exists (via a locked read) before insert.
 *
 * `status` is a plain string (not a DB enum) — same lesson already recorded
 * for `advertisements`/`traveler_verifications`/`contact_requests`/
 * `interactions`: enum columns need doctrine/dbal (not installed) to alter
 * later. Validity is enforced at the application layer via
 * App\Enums\ReportStatus (backed string enum). Only `open` is ever written
 * by this Phase — `under_review`/`resolved`/`dismissed` are schema-ready for
 * the staff moderation lifecycle Phase 15B-C will add; no transition method
 * exists yet.
 *
 * `reporter_id` uses restrictOnDelete() — mirrors `interactions.owner_id`'s
 * exact precedent: report history must survive, and this project never hard
 * deletes a User (SoftDeletes only). `resolved_by` uses nullOnDelete() —
 * mirrors `interactions.resolved_by`/`traveler_verifications.reviewed_by`:
 * incidental metadata about who acted, not a row the report cannot exist
 * without.
 *
 * No phone, Telegram username, released contact detail, or identity
 * document is ever a column on this table — `explanation` is free text
 * supplied by the reporter about the reported behavior, validated
 * (nullable, max 2000) by App\Services\ReportService::submit() before the
 * row is ever written.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reports', function (Blueprint $table) {
            $table->id();

            $table->foreignId('reporter_id')->constrained('users')->restrictOnDelete();
            $table->string('reportable_type');
            $table->unsignedBigInteger('reportable_id');

            $table->string('category', 30);
            $table->text('explanation')->nullable();

            $table->string('status', 20)->default('open');

            $table->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('resolved_at')->nullable();
            $table->text('resolution_notes')->nullable();

            $table->timestamps();

            $table->index(['reportable_type', 'reportable_id']);

            // Primary query this domain runs most often — "does this
            // reporter already have an open/under_review report against
            // this exact target" — served as a genuine (non-unique) index,
            // mirroring the identical composite-index precedent on
            // `contact_requests` (advertisement_id, requester_id, status).
            $table->index(['reporter_id', 'reportable_type', 'reportable_id', 'status']);

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reports');
    }
};
