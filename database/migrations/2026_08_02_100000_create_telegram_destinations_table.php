<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 17E-B — durable storage for Telegram broadcast destinations,
 * replacing the two flat `TELEGRAM_CHAT_ID_GROUP`/`TELEGRAM_CHAT_ID_CHANNEL`
 * env vars as the source of truth. Those env vars remain a fallback — see
 * App\Models\TelegramDestination::resolveChatId() — so this migration by
 * itself changes zero observable behavior; behavior only stays identical
 * once database/seeders/TelegramDestinationsSeeder has copied the current
 * env values into the one seeded `is_default` row.
 *
 * No `origin_country`/`destination_country` route-matching columns yet —
 * deliberately deferred until a real second route exists to design that
 * against (see the Phase 17E architecture report). `code`/`label` exist
 * only to identify a row for a future admin UI; nothing reads them yet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_destinations', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('label');
            $table->string('chat_id_group')->nullable();
            $table->string('chat_id_channel')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_destinations');
    }
};
