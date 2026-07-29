<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 15B-A — UserBlock domain foundation. One row per ordered
 * (blocker_id, blocked_id) pair, enforced by a hard unique database
 * constraint — an explicit, approved product decision (owner decision):
 * block/unblock toggles `status` in place on the same row rather than
 * inserting a new historical row each cycle, since a real (portable across
 * MySQL and the sqlite test driver) conditional/partial unique index is not
 * available in this project. The row itself is never deleted, so the fact
 * that a block relationship once existed between two users is always
 * preserved — only the full multi-cycle timeline (if the pair blocked and
 * unblocked more than once) is not.
 *
 * `status` is a plain string (not a DB enum) — same lesson already recorded
 * for every other status column in this project. Validity is enforced at
 * the application layer via App\Enums\UserBlockStatus (backed string enum).
 *
 * Both `blocker_id` and `blocked_id` use restrictOnDelete() — mirrors
 * `interactions.owner_id`/`requester_id`'s exact precedent: block history
 * must survive, and this project never hard deletes a User (SoftDeletes
 * only).
 *
 * No phone, Telegram username, or released contact detail is ever a column
 * on this table — a block is purely a relationship between two user IDs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_blocks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('blocker_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('blocked_id')->constrained('users')->restrictOnDelete();

            $table->string('status', 20)->default('active');

            $table->timestamp('blocked_at')->nullable();
            $table->timestamp('unblocked_at')->nullable();

            $table->timestamps();

            // Duplicate-active-block prevention is enforced by this hard
            // constraint (unlike contact_requests, which deliberately has
            // none — see that migration's own docblock) — an explicit,
            // approved deviation for this domain: at most one row may ever
            // exist per ordered pair, so a duplicate block attempt is
            // structurally impossible rather than merely
            // Service-serialized.
            $table->unique(['blocker_id', 'blocked_id']);

            // blocker_id is already the leading column of the composite
            // unique index above (and therefore already efficiently
            // queryable alone); blocked_id needs its own index to make the
            // reverse-direction half of every bidirectional isBlocked()
            // check equally efficient.
            $table->index('blocked_id');

            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_blocks');
    }
};
