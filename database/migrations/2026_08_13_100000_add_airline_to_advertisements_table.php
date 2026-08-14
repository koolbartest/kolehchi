<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds an optional airline/airline-company field for traveler
 * advertisements (type=traveler). Not required for cargo/companion ads —
 * left nullable, no default. Additive-only: no existing column is
 * modified or dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('advertisements', function (Blueprint $table) {
            $table->string('airline')->nullable()->after('travel_date');
        });
    }

    public function down(): void
    {
        Schema::table('advertisements', function (Blueprint $table) {
            $table->dropColumn('airline');
        });
    }
};
