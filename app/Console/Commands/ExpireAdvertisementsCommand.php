<?php

namespace App\Console\Commands;

use App\Models\Advertisement;
use App\Services\AdvertisementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 12A — the sweep promised (but never built) by the docblocks of
 * Advertisement::isDueForExpiration()/scopeDueForExpiration() since Phase 2
 * Slice 2: "a Command in a later phase will consume this." Mirrors
 * App\Console\Commands\ExpireTravelerVerificationsCommand's shape
 * (chunkById, Scanned/Expired/Skipped reporting, idempotent-by-construction)
 * with one deliberate difference: this command never writes to the
 * Advertisement model directly. Every transition goes through
 * App\Services\AdvertisementService::expireDueForSystemSweep() — see that
 * method's docblock for why a dedicated system-safe method exists instead
 * of reusing transitionAsModerator() or a synthetic actor.
 *
 * chunkById() (not offset-based chunk()) is required here for the same
 * reason as the traveler-verification sweep: each row leaves the
 * dueForExpiration() WHERE clause's matching set the moment it is
 * transitioned, and an offset-based chunk() can skip rows across page
 * boundaries when the underlying result set shrinks mid-scan.
 *
 * One failed record must never abort the sweep for the rest of the queue —
 * a single unexpected exception (e.g. a transient DB error) is caught per
 * record, logged with only the advertisement id (never any content field),
 * and counted as Failed; the loop continues to the next record regardless.
 * The command's own exit code reflects whether any failures occurred, so a
 * Cron/monitoring integration can alert without parsing output text.
 */
class ExpireAdvertisementsCommand extends Command
{
    protected $signature = 'koolbar:expire-advertisements';

    protected $description = 'آگهی‌های published که expires_at آن‌ها گذشته را به Expired تبدیل می‌کند.';

    private const CHUNK_SIZE = 100;

    public function handle(AdvertisementService $advertisements): int
    {
        $scanned = 0;
        $expired = 0;
        $skipped = 0;
        $failed = 0;

        Advertisement::query()
            ->dueForExpiration()
            ->chunkById(self::CHUNK_SIZE, function ($batch) use ($advertisements, &$scanned, &$expired, &$skipped, &$failed) {
                foreach ($batch as $advertisement) {
                    $scanned++;

                    try {
                        $result = $advertisements->expireDueForSystemSweep($advertisement);

                        if ($result === null) {
                            $skipped++;
                        } else {
                            $expired++;
                        }
                    } catch (Throwable $e) {
                        $failed++;

                        Log::error('Advertisement auto-expiration failed for one record; continuing with the remaining queue.', [
                            'advertisement_id' => $advertisement->id,
                            'exception' => $e->getMessage(),
                        ]);
                    }
                }
            });

        $this->info("Scanned: {$scanned}");
        $this->info("Expired: {$expired}");
        $this->info("Skipped: {$skipped}");
        $this->info("Failed: {$failed}");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
