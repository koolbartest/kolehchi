<?php

namespace Database\Seeders;

use App\Models\ReservedUsername;
use App\Support\UsernameNormalizer;
use Illuminate\Database\Seeder;

/**
 * Approved STARTING seed list only (per the Kolehchi registration redesign
 * decision) — not exhaustive. The reserved list is admin-manageable via the
 * `reserved_usernames` table; more entries are added later without code
 * changes. Idempotent: safe to re-run.
 *
 * Several raw labels below intentionally normalize to the same value (e.g.
 * the three "کوله‌چی" spacing variants) — that collapse is the point: one
 * reserved row blocks every bypass spelling at once.
 */
class ReservedUsernameSeeder extends Seeder
{
    public function run(): void
    {
        $entries = [
            // Founder/team identity (Latin + Persian variants)
            ['label' => 'Shahram', 'reason' => 'Founder/team identity'],
            ['label' => 'شهرام', 'reason' => 'Founder/team identity'],
            ['label' => 'Shima', 'reason' => 'Founder/team identity'],
            ['label' => 'شیما', 'reason' => 'Founder/team identity'],
            ['label' => 'Shirin', 'reason' => 'Founder/team identity'],
            ['label' => 'شیرین', 'reason' => 'Founder/team identity'],
            ['label' => 'Persepolis', 'reason' => 'Founder/team identity'],
            ['label' => 'پرسپولیس', 'reason' => 'Founder/team identity'],

            // Platform/brand identity
            ['label' => 'Kolehchi', 'reason' => 'Platform brand name'],
            ['label' => 'کوله‌چی', 'reason' => 'Platform brand name'],
            ['label' => 'کوله چی', 'reason' => 'Platform brand name'],
            ['label' => 'کولهچی', 'reason' => 'Platform brand name'],
            ['label' => 'Koolbar Vancouver', 'reason' => 'Platform brand name'],
            ['label' => 'کولبر ونکوور', 'reason' => 'Platform brand name'],

            // System/role names
            ['label' => 'admin', 'reason' => 'System role name'],
            ['label' => 'ادمین', 'reason' => 'System role name'],
            ['label' => 'administrator', 'reason' => 'System role name'],
            ['label' => 'root', 'reason' => 'System role name'],
            ['label' => 'support', 'reason' => 'System role name'],
            ['label' => 'moderator', 'reason' => 'System role name'],
            ['label' => 'system', 'reason' => 'System role name'],
            ['label' => 'staff', 'reason' => 'System role name'],
        ];

        foreach ($entries as $entry) {
            $normalized = UsernameNormalizer::normalize($entry['label']);

            ReservedUsername::updateOrCreate(
                ['normalized_value' => $normalized],
                ['label' => $entry['label'], 'reason' => $entry['reason']]
            );
        }
    }
}
