<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // Kolehchi registration redesign Slice 1: initial registration no
        // longer collects `name` (moved to a later profile-completion step,
        // Slice 3). `name` must therefore be nullable between registration
        // and profile completion. Existing rows already have a value, so
        // this relaxation is non-destructive.
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('name')->nullable(false)->change();
        });
    }
};
