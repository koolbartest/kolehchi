<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('display_name');
            $table->string('avatar_path')->nullable();
            $table->text('bio')->nullable();
            $table->string('country_code', 2)->nullable();
            $table->string('city')->nullable();
            $table->boolean('show_phone')->default(false);
            $table->boolean('show_telegram')->default(true);
            $table->enum('contact_preference', ['telegram', 'phone', 'both'])->default('telegram');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};
