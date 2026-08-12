<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 18A — Commercial Advertisement (sponsor text/banner placement)
 * domain foundation. This is a distinct concept from `advertisements`
 * (cargo/traveler/companion listings, App\Models\Advertisement): a
 * Commercial Advertisement is staff-authored directly (no public
 * submission/approval workflow of its own) and is never published to
 * Telegram or reportable — see the Phase 18 plan §2/§3 for the full
 * out-of-scope list. No relationship, foreign key, or shared table exists
 * between the two domains.
 *
 * `type`, `placement`, and `status` are plain `string` columns, not DB
 * enums — the same lesson already recorded on `advertisements`/
 * `traveler_verifications`/`contact_requests`/`interactions`/`reports`/
 * `reviews`: enum columns need doctrine/dbal (not installed) to alter
 * later. Validity is enforced at the application layer via
 * App\Enums\CommercialAdvertisementType/Placement/Status (backed string
 * enums), cast on the model. No transition method exists yet — that is
 * App\Services\CommercialAdvertisementService, Phase 18B.
 *
 * `starts_at`/`ends_at` are both required (`not null`, no `nullable()`),
 * reading the source requirement's "start/end schedule" literally as a
 * closed window rather than an open-ended run. If open-ended sponsorships
 * are later wanted, that is a schema change (a new migration), not a
 * behavior toggle.
 *
 * `rotation_weight` is a plain `unsignedInteger` (default 1), consumed by
 * the not-yet-built CommercialAdvertisementQueryService::
 * eligibleForPlacement() (Phase 18B) to weight selection among multiple
 * simultaneously-eligible placements for the same slot. No DB CHECK
 * constraint is used — this project has no precedent for DB-level CHECK
 * constraints anywhere; bounded-value validity is always enforced at the
 * application layer.
 *
 * `created_by` uses `restrictOnDelete()`, mirroring `reports.reporter_id`'s
 * exact precedent: this row's provenance must survive, and this project
 * never hard-deletes a User (SoftDeletes only) — so this constraint is
 * never expected to actually block a real delete in practice, but exists
 * as the same defense-in-depth documented on every comparable FK in this
 * project.
 *
 * `deleted_at` (SoftDeletes) mirrors `advertisements`' own soft-delete
 * precedent — a Commercial Advertisement is never hard-deleted through the
 * normal admin flow.
 *
 * No `reportable`-side change (Report's polymorphic morph map is untouched)
 * — Commercial Advertisements are not one of the three approved report
 * targets (User, Advertisement, Interaction). No column here stores phone,
 * Telegram username, released contact detail, or any identity document.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commercial_advertisements', function (Blueprint $table) {
            $table->id();

            $table->string('type', 20);
            $table->string('placement', 30);

            $table->string('title', 255);
            $table->text('body')->nullable();
            $table->string('image_path')->nullable();
            $table->string('link_url');

            $table->timestamp('starts_at');
            $table->timestamp('ends_at');

            $table->unsignedInteger('rotation_weight')->default(1);

            $table->string('status', 20)->default('active');

            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();

            $table->timestamps();
            $table->softDeletes();

            // Primary query this domain will run most often once Phase 18B's
            // CommercialAdvertisementQueryService exists — "which ads are
            // currently eligible for this placement" filters on exactly
            // this composite. Mirrors the reasoning behind `advertisements`'
            // ['type', 'status', 'published_at'] index.
            $table->index(['placement', 'status', 'starts_at', 'ends_at'], 'commercial_ads_placement_window_idx');

            // Mirrors `reports.status`'s standalone index — served for the
            // future admin list's status filter (Phase 18C).
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commercial_advertisements');
    }
};
