<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 14A — Interaction domain foundation. Created automatically the
 * instant a ContactRequest transitions to `accepted`
 * (App\Services\ContactRequestService::accept(), in the same database
 * transaction — see that method's docblock), never as a separate
 * user-triggered action.
 *
 * `status` is a plain string (not a DB enum), following the exact same
 * lesson already recorded for `advertisements`/`traveler_verifications`/
 * `contact_requests`: enum columns need doctrine/dbal (not installed) to
 * alter later. Validity/representation is enforced at the application
 * layer via App\Enums\InteractionStatus (a native PHP backed enum,
 * approved specifically for this domain — owner decision, matching
 * ContactRequestStatus's precedent rather than the plain-constant
 * convention used elsewhere).
 *
 * A hard unique constraint on `contact_request_id` is an explicit,
 * approved product decision (unlike `contact_requests` itself, which
 * deliberately has no unique constraint on advertisement_id/requester_id
 * to allow legitimate historical re-requests): an Interaction, once
 * created, is permanent — cancellation is final, and no second Interaction
 * may ever be created for the same ContactRequest.
 *
 * All three foreign keys use restrictOnDelete() — an explicit, approved
 * deviation from `contact_requests`' own cascading FKs — so Interaction
 * lifecycle/audit history survives even if a future deletion or
 * anonymization workflow is introduced elsewhere. Any such future
 * deletion/anonymization behavior must be its own, separately approved
 * feature; this migration does not anticipate or enable one.
 *
 * No phone, Telegram username, or released contact detail is ever stored
 * on this table — Interaction is purely a completion/dispute/cancellation
 * tracker between two already-connected parties; contact details remain
 * exclusively behind App\Services\ContactRequestService::releasedContact()
 * (Phase 13D).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interactions', function (Blueprint $table) {
            $table->id();

            $table->foreignId('contact_request_id')->unique()->constrained('contact_requests')->restrictOnDelete();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('requester_id')->constrained('users')->restrictOnDelete();

            $table->string('status', 20)->default('active');

            $table->timestamp('owner_confirmed_at')->nullable();
            $table->timestamp('requester_confirmed_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('disputed_at')->nullable();
            $table->text('dispute_reason')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('interactions');
    }
};
