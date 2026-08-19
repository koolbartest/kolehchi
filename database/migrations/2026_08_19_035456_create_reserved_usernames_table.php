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
        // DB-backed (not a hard-coded config array) so this list stays
        // admin-manageable later without code changes — see
        // App\Models\ReservedUsername and database\seeders\ReservedUsernameSeeder
        // for the approved starting seed list. `normalized_value` is the
        // canonical form produced by App\Support\UsernameNormalizer (case
        // folded, Persian/Arabic Yeh/Kaf unified, spaces/hyphen/underscore/
        // zero-width/half-space stripped) so lookups are bypass-resistant.
        Schema::create('reserved_usernames', function (Blueprint $table) {
            $table->id();
            $table->string('normalized_value')->unique();
            $table->string('label');
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reserved_usernames');
    }
};
