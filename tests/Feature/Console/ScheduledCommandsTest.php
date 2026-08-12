<?php

namespace Tests\Feature\Console;

use Illuminate\Console\Scheduling\Schedule;
use Tests\TestCase;

/**
 * Hardening & Launch — Performance validation (MEDIUM finding). Of the five
 * daily/hourly sweeps registered in routes/console.php, koolbar:expire-suspensions
 * and koolbar:expire-traveler-verifications were the only two missing
 * ->withoutOverlapping() — a real resource-contention risk on shared cPanel
 * hosting's limited concurrent-process budget if either run overlapped its
 * own next scheduled tick.
 *
 * This resolves the actual runtime App\Illuminate\Console\Scheduling\Schedule
 * instance (the same singleton routes/console.php registers its events
 * against) and asserts overlap prevention is genuinely active on both
 * events — not a grep/read of routes/console.php's source text, which could
 * pass even if the method were commented out, misspelled inside a string, or
 * otherwise not actually wired into the scheduler at runtime.
 */
class ScheduledCommandsTest extends TestCase
{
    public function test_expire_suspensions_command_has_overlap_prevention(): void
    {
        $this->assertCommandHasOverlapPrevention('koolbar:expire-suspensions');
    }

    public function test_expire_traveler_verifications_command_has_overlap_prevention(): void
    {
        $this->assertCommandHasOverlapPrevention('koolbar:expire-traveler-verifications');
    }

    private function assertCommandHasOverlapPrevention(string $signature): void
    {
        /** @var Schedule $schedule */
        $schedule = app(Schedule::class);

        $event = collect($schedule->events())
            ->first(fn ($event) => str_contains((string) $event->command, $signature));

        $this->assertNotNull($event, "No scheduled event is registered for '{$signature}'.");
        $this->assertTrue(
            $event->withoutOverlapping,
            "'{$signature}' is registered but does not have withoutOverlapping() enabled."
        );
    }
}
