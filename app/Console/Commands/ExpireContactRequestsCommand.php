<?php

namespace App\Console\Commands;

use App\Models\ContactRequest;
use App\Services\ContactRequestService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Phase 13E — the sweep promised (but never built) by the docblocks of
 * ContactRequest::isDueForExpiration() since Phase 13C-1: "no scheduled
 * sweep exists yet to flip such rows to expired." Mirrors
 * App\Console\Commands\ExpireAdvertisementsCommand's shape exactly
 * (chunkById, Scanned/Expired/Skipped/Failed reporting,
 * idempotent-by-construction) for the same reasons that command documents:
 * this command never writes to the ContactRequest model directly — every
 * transition goes through
 * App\Services\ContactRequestService::expireDueForSystemSweep(), which
 * re-locks and re-checks each row itself before writing anything.
 *
 * chunkById() (not offset-based chunk()) is required here for the same
 * reason as the Advertisement/TravelerVerification sweeps: each row leaves
 * the dueForExpiration() WHERE clause's matching set the moment it is
 * transitioned, and an offset-based chunk() can skip rows across page
 * boundaries when the underlying result set shrinks mid-scan.
 *
 * One failed record must never abort the sweep for the rest of the queue —
 * a single unexpected exception (e.g. a transient DB error) is caught per
 * record, logged with only the contact_request id (never any content
 * field, and never any phone/Telegram value — this method never reads
 * either), and counted as Failed; the loop continues to the next record
 * regardless. The command's own exit code reflects whether any failures
 * occurred, so a Cron/monitoring integration can alert without parsing
 * output text.
 */
class ExpireContactRequestsCommand extends Command
{
    protected $signature = 'koolbar:expire-contact-requests';

    protected $description = 'درخواست‌های تماس pending که expires_at آن‌ها گذشته را به Expired تبدیل می‌کند.';

    private const CHUNK_SIZE = 100;

    public function handle(ContactRequestService $contactRequests): int
    {
        $scanned = 0;
        $expired = 0;
        $skipped = 0;
        $failed = 0;

        ContactRequest::query()
            ->dueForExpiration()
            ->chunkById(self::CHUNK_SIZE, function ($batch) use ($contactRequests, &$scanned, &$expired, &$skipped, &$failed) {
                foreach ($batch as $contactRequest) {
                    $scanned++;

                    try {
                        $result = $contactRequests->expireDueForSystemSweep($contactRequest);

                        if ($result === null) {
                            $skipped++;
                        } else {
                            $expired++;
                        }
                    } catch (Throwable $e) {
                        $failed++;

                        Log::error('Contact request auto-expiration failed for one record; continuing with the remaining queue.', [
                            'contact_request_id' => $contactRequest->id,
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
