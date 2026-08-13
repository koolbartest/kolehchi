<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contact-disclosure redesign — adds the new show_email privacy toggle
 * alongside the existing show_phone/show_telegram/contact_preference
 * columns. Purely additive: show_telegram and contact_preference are left
 * in place, unmodified, and simply stop being consumed by
 * App\Services\ContactRequestService::releasedContact() and the Profile
 * Edit UI (see that service's updated docblock) — kept for backward
 * compatibility with any existing data, not read or written by the new
 * flow.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->boolean('show_email')->default(false)->after('show_telegram');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('show_email');
        });
    }
};
