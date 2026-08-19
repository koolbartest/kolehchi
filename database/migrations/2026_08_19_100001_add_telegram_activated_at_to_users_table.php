<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolehchi registration redesign Slice 4 — additive, nullable, no backfill.
 * Mirrors email_verified_at's shape (a moment-in-time marker, not a
 * boolean flag) rather than adding a new profile_completed-style derived
 * check, because unlike Slice 3's hasCompletedProfile() there is no
 * existing pair of columns this state could be safely derived from —
 * Telegram activation is a genuinely new fact about the user, not a
 * recombination of data already written elsewhere.
 *
 * Existing users (including admins/owner/pre-existing Telegram-linked
 * accounts) are entirely unaffected: this column defaults null for every
 * existing row, no advertisement/contact gating reads it yet (that is
 * Slice 5), and nothing here forces a relink of an already-linked
 * telegram_user_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('telegram_activated_at')->nullable()->after('telegram_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('telegram_activated_at');
        });
    }
};
