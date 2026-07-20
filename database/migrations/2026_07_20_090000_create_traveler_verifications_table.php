<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 2 Slice 10A — Registered Traveler backend foundation.
 *
 * Deliberately a separate table from `advertisements`, per the note left in
 * `2026_07_19_090000_create_advertisements_table.php`: traveler
 * verification is per-trip, not a permanent flag on the user, and the
 * advertisement link is optional (a traveler can register without ever
 * having posted/claimed an advertisement) — approved product decision for
 * this slice.
 *
 * `status` is a plain string (not a DB enum) from the start, following the
 * lesson already recorded in
 * `2026_07_19_093000_convert_advertisements_status_to_string_column.php`:
 * enum columns need doctrine/dbal (not installed) to alter later and are
 * not portable between MySQL and the sqlite test driver. Validity is
 * enforced at the application layer only (`TravelerVerification::STATUSES`).
 *
 * `flight_date` is a plain `date` — no time-of-day, no timezone column —
 * the same pattern already used by `advertisements.travel_date`. Comparing
 * whole calendar dates only (never a specific time-of-day) is what keeps
 * the "active until one day after flight date" expiration rule correct
 * regardless of which country/timezone the traveler or reviewing staff is
 * in; there is no other timezone-handling convention anywhere else in this
 * project to mirror.
 *
 * `contact_phone` is intentionally a plain, unencrypted string (unlike
 * `users.phone_encrypted`), since it is not an identity/uniqueness field.
 * The approved "private, staff-only" decision is enforced by keeping it out
 * of the model's serialized output (`TravelerVerification::$hidden`) and by
 * `AuditLogService`'s existing recursive `phone`-fragment redaction, not by
 * column-level encryption.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('traveler_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('advertisement_id')->nullable()->constrained('advertisements')->nullOnDelete();

            $table->string('status', 20)->default('pending');

            $table->string('origin_country', 2)->nullable();
            $table->string('origin_city')->nullable();
            $table->string('destination_country', 2)->nullable();
            $table->string('destination_city')->nullable();
            $table->date('flight_date');

            $table->string('contact_phone')->nullable();
            $table->text('notes')->nullable();
            $table->text('rejection_reason')->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();
            $table->softDeletes();

            // Supports both the internal status filter and the
            // due-for-expiration sweep (status=approved, flight_date in the
            // past) without a table scan.
            $table->index(['status', 'flight_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('traveler_verifications');
    }
};
