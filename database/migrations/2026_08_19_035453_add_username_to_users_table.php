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
        Schema::table('users', function (Blueprint $table) {
            // Nullable + unique: pre-existing users (admin/owner/test accounts
            // created before this rollout) keep username = NULL indefinitely.
            // Multiple NULLs never collide under a unique index (MySQL,
            // PostgreSQL, and SQLite all treat NULL as distinct from NULL), so
            // no backfill is needed. Login remains email-based, never username.
            $table->string('username', 30)->nullable()->unique()->after('email');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
