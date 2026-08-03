<?php

namespace App\Console\Commands;

use App\Enums\CommercialAdvertisementStatus;
use App\Models\CommercialAdvertisement;
use App\Services\CommercialAdvertisementService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 18F — the sweep promised (but never built) by
 * App\Services\CommercialAdvertisementService::expireDueForSystemSweep()'s
 * own Phase 18B docblock: "Not called from anywhere yet ... Exists now, in
 * isolation, so it can be reviewed and tested before any real row is
 * affected by it." Mirrors App\Console\Commands\ExpireAdvertisementsCommand's
 * exact shape (chunkById, Scanned/Expired/Skipped/Failed reporting,
 * per-record failure isolation, idempotent-by-construction) with one
 * structural difference: the "due" query is built directly here with plain
 * `where()` clauses rather than a model scope — App\Models\
 * CommercialAdvertisement deliberately has no query scope of its own (see
 * that model's Phase 18A docblock: eligibility/expiration-window logic is
 * centralized in the Service/Query Service layer, never duplicated as a
 * second definition on the model), so this command's query condition
 * (`status = active AND ends_at <= now()`) exists in exactly one place:
 * here, matching precisely what
 * CommercialAdvertisementService::expireDueForSystemSweep() itself
 * re-checks under lockForUpdate() before writing.
 *
 * chunkById() (not offset-based chunk()) is required for the same reason
 * as every other sweep in this project: each row leaves this query's
 * matching set the moment it is transitioned to `expired`, and an
 * offset-based chunk() can skip rows across page boundaries when the
 * underlying result set shrinks mid-scan.
 *
 * One failed record must never abort the sweep for the rest of the queue —
 * a single unexpected exception (e.g. a transient DB error) is caught per
 * record, logged with only the row id (never title/body/link_url), and
 * counted as Failed; the loop continues to the next record regardless. The
 * command's own exit code reflects whether any failures occurred, so a
 * Cron/monitoring integration can alert without parsing output text.
 */
class ExpireCommercialAdvertisementsCommand extends Command
{
    protected $signature = 'koolbar:expire-commercial-advertisements';

    protected $description = 'Transitions active Commercial Advertisements (sponsor placements) whose ends_at has passed to expired.';

    private const CHUNK_SIZE = 100;

    public function handle(CommercialAdvertisementService $commercialAdvertisements): int
    {
        $scanned = 0;
        $expired = 0;
        $skipped = 0;
        $failed = 0;

        CommercialAdvertisement::query()
            ->where('status', CommercialAdvertisementStatus::Active->value)
            ->where('ends_at', '<=', now())
            ->chunkById(self::CHUNK_SIZE, function ($batch) use ($commercialAdvertisements, &$scanned, &$expired, &$skipped, &$failed) {
                foreach ($batch as $commercialAdvertisement) {
                    $scanned++;

                    try {
                        $result = $commercialAdvertisements->expireDueForSystemSweep($commercialAdvertisement);

                        if ($result === null) {
                            $skipped++;
                        } else {
                            $expired++;
                        }
                    } catch (Throwable $e) {
                        $failed++;

                        Log::error('Commercial Advertisement auto-expiration failed for one record; continuing with the remaining queue.', [
                            'commercial_advertisement_id' => $commercialAdvertisement->id,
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
