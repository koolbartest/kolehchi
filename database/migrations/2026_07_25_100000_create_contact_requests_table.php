<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 13A — Contact Request domain foundation. Read-only-so-far Release 1
 * backlog item (docs/PHASE_13_SOURCE_PACK_FA.md §3 "Contact requests and
 * contact release"): a logged-in user requesting contact for another
 * user's Advertisement (listing), gated behind an accept/decline step
 * before any contact detail is ever released (that release logic is a
 * later, separately approved slice — nothing here stores or exposes a
 * phone number or Telegram username).
 *
 * `status` is a plain string (not a DB enum), following the exact lesson
 * already recorded in
 * `2026_07_19_093000_convert_advertisements_status_to_string_column.php`
 * and repeated in `2026_07_20_090000_create_traveler_verifications_table.php`:
 * DB enum columns need doctrine/dbal (not installed in this project) to
 * alter later and are not portable between MySQL and the sqlite test
 * driver. Validity is enforced at the application layer only — see
 * App\Enums\ContactRequestStatus (a native PHP backed enum this time,
 * approved specifically for this domain; every prior Phase 2 status is a
 * plain class-constant string instead, so this is a deliberate,
 * explicitly-approved first use of a real enum in this project, not a
 * silent retrofit of the older convention).
 *
 * `owner_id` is a genuine, separately-stored column — not merely derived
 * on read via a join to `advertisements.user_id` — because it is an
 * immutable ownership *snapshot* at the moment the request was created
 * (approved product decision): if the underlying Advertisement were ever
 * reassigned to a different owner in the future (no such feature exists
 * today, but this column's whole purpose is to not silently follow that
 * hypothetical), a historical ContactRequest must still show who actually
 * owned the listing when the request was made and accepted/declined, not
 * whoever owns it now. App\Services\ContactRequestService is the only
 * place this column is ever set, always derived from
 * `$advertisement->user_id` at creation time — never accepted from caller
 * input (see that class's docblock).
 *
 * No unique database constraint exists on (advertisement_id, requester_id)
 * or any variant of it — explicit product/architecture decision for this
 * Slice: a real unique index would make it structurally impossible for the
 * same requester to ever have a second (historical, declined/cancelled)
 * ContactRequest row for the same Advertisement, which must remain legal
 * (e.g. request → declined → request again later once circumstances
 * change). Duplicate-*active*-request prevention is enforced centrally and
 * only in App\Services\ContactRequestService, inside a transaction with
 * row locking on the parent Advertisement (see that class's docblock for
 * the exact mechanism) — never at the schema level.
 *
 * No free-text message field exists on this table in this Slice (approved
 * scope boundary) — this is deliberately not a mini-inbox yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('contact_requests', function (Blueprint $table) {
            $table->id();

            $table->foreignId('advertisement_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requester_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();

            $table->string('status', 20)->default('pending');
            $table->timestamp('expires_at')->nullable();

            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();

            $table->timestamps();

            // `advertisement_id`/`requester_id`/`owner_id` are each already
            // indexed implicitly via their own constrained() foreign key
            // (same documented convention as
            // `2026_07_19_090000_create_advertisements_table.php`). The
            // composite below additionally serves the one query this
            // domain runs most often — "does this requester already have
            // a pending request for this advertisement" — as a genuine
            // (non-unique) index, not a uniqueness constraint.
            $table->index(['advertisement_id', 'requester_id', 'status']);

            // Supports both a plain status filter (a future moderation/
            // inbox view) and the not-yet-built pending-expiration sweep
            // (status=pending, expires_at in the past) without a table
            // scan — same shape as the composite index already used for
            // exactly this purpose on `traveler_verifications`.
            $table->index(['status', 'expires_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('contact_requests');
    }
};
