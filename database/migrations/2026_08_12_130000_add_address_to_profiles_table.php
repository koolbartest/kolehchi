<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds an optional, private address field to the user profile. Private
 * account/profile information only — never exposed to other users or
 * through Contact Request disclosure (App\Services\ContactRequestService
 * ::releasedContact() deliberately never reads this column). country_code
 * and city remain separate, unrelated existing columns.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->string('address', 500)->nullable()->after('city');
        });
    }

    public function down(): void
    {
        Schema::table('profiles', function (Blueprint $table) {
            $table->dropColumn('address');
        });
    }
};
