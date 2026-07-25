<?php

namespace App\Console\Commands;

use App\Models\Advertisement;
use App\Services\AdvertisementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 12B-3 — a manually-invoked, never-scheduled operator command that
 * retroactively populates `expires_at` for published Advertisement rows
 * that predate Slice 12B-2 (i.e. were created/approved/restored before
 * AdvertisementService started setting `expires_at` on those paths, and so
 * still have it null). Every real write goes through
 * AdvertisementService::backfillExpiresAtForSystemSweep() — see that
 * method's own docblock for the full lock/recheck/idempotency contract;
 * this command duplicates none of that logic, only iterates and reports.
 *
 * Safe by construction, not by convention:
 * - Dry-run is the default. Nothing is written unless `--apply` is passed
 *   explicitly on the command line.
 * - Even in `--apply` mode, this command never calls the guarded write
 *   method for a row it has already predicted (via the same central
 *   AdvertisementService::calculateExpiresAt() the write method itself
 *   uses) would remain null — there is nothing to gain from attempting a
 *   write that both this command and the write method already know will
 *   be a no-op, and the "remains null" report bucket is accurate either
 *   way.
 * - chunkById() (not offset-based chunk()), for the same reason as
 *   App\Console\Commands\ExpireAdvertisementsCommand: `--apply` moves rows
 *   out of the `expires_at IS NULL` WHERE clause mid-scan, and an
 *   offset-based chunk() can skip rows across page boundaries when the
 *   matching set shrinks underneath it.
 */
class BackfillAdvertisementExpirationCommand extends Command
{
    protected $signature = 'koolbar:backfill-advertisement-expiration
        {--apply : Actually write changes. Without this flag, nothing is written — the command only reports what it would do.}
        {--chunk=100 : Number of candidate rows to process per chunk.}';

    protected $description = 'Retroactively populates expires_at for published advertisements that still have it null. Dry-run by default; pass --apply to write.';

    public function handle(AdvertisementService $advertisements): int
    {
        $apply = (bool) $this->option('apply');
        $chunkSize = max(1, (int) $this->option('chunk'));

        $inspected = 0;
        $populated = 0;
        $remainsNull = 0;
        $skipped = 0;
        $failed = 0;

        Advertisement::query()
            ->where('status', Advertisement::STATUS_PUBLISHED)
            ->whereNull('expires_at')
            ->chunkById($chunkSize, function ($batch) use (
                $advertisements,
                $apply,
                &$inspected,
                &$populated,
                &$remainsNull,
                &$skipped,
                &$failed,
            ) {
                foreach ($batch as $advertisement) {
                    $inspected++;

                    try {
                        // Same central method the guarded write below relies
                        // on internally — used here read-only, purely to
                        // categorize this row for the summary (in both dry
                        // run and apply mode), never as a second/duplicate
                        // formula.
                        $predicted = $advertisements->calculateExpiresAt(
                            $advertisement,
                            $advertisement->published_at ?? now(),
                        );

                        if ($predicted === null) {
                            $remainsNull++;

                            continue;
                        }

                        if (! $apply) {
                            $populated++;

                            continue;
                        }

                        $result = $advertisements->backfillExpiresAtForSystemSweep($advertisement);

                        if ($result !== null) {
                            $populated++;
                        } else {
                            // Eligible when this command read it, but no
                            // longer eligible by the time the write method's
                            // own lock was acquired — e.g. a real
                            // approve()/restore()/update() call, or another
                            // concurrent run of this same command, already
                            // populated (or otherwise changed) the row
                            // first. Never overwritten; simply counted.
                            $skipped++;
                        }
                    } catch (Throwable $e) {
                        $failed++;

                        Log::error('Advertisement expiration backfill failed for one record; continuing with the remaining queue.', [
                            'advertisement_id' => $advertisement->id,
                            'exception' => $e->getMessage(),
                        ]);
                    }
                }
            });

        $this->info($apply ? 'Mode: apply' : 'Mode: dry-run (pass --apply to write changes)');
        $this->info("Inspected: {$inspected}");
        $this->info(($apply ? 'Populated' : 'Would populate').": {$populated}");
        $this->info("Remains null: {$remainsNull}");
        $this->info("Skipped: {$skipped}");
        $this->info("Failed: {$failed}");

        return $failed > 0 ? self::FAILURE : self::SUCCESS;
    }
}
