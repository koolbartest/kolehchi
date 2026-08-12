<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Expired suspension cleanup
|--------------------------------------------------------------------------
| Runs hourly to reactivate users whose temporary suspension has expired.
| Requires the server cron to execute `php artisan schedule:run`.
*/
Schedule::command('koolbar:expire-suspensions')->hourly()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Registered Traveler expiration sweep
|--------------------------------------------------------------------------
| Runs daily to expire approved TravelerVerification records whose active
| window (flight_date + 1 grace day) has passed. See
| App\Console\Commands\ExpireTravelerVerificationsCommand.
| Requires the server cron to execute `php artisan schedule:run`.
*/
Schedule::command('koolbar:expire-traveler-verifications')->daily()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Advertisement expiration sweep
|--------------------------------------------------------------------------
| Runs daily to expire published Advertisement records whose expires_at
| has passed. See App\Console\Commands\ExpireAdvertisementsCommand and
| App\Services\AdvertisementService::expireDueForSystemSweep(). Note: no
| current create/approve/restore path ever sets expires_at (Phase 12A
| deliberately does not add one — a separate Phase 12B decision), so this
| sweep is dormant until something else starts populating that column.
| withoutOverlapping() prevents a slow run from overlapping the next
| scheduled tick; App\Services\AdvertisementService::
| expireDueForSystemSweep()'s own row-level lockForUpdate() is the
| correctness guarantee for a manual run racing the scheduled one.
| Requires the server cron to execute `php artisan schedule:run`.
*/
Schedule::command('koolbar:expire-advertisements')->daily()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Contact Request expiration sweep
|--------------------------------------------------------------------------
| Runs daily to expire pending ContactRequest records whose expires_at has
| passed. See App\Console\Commands\ExpireContactRequestsCommand and
| App\Services\ContactRequestService::expireDueForSystemSweep().
| withoutOverlapping() prevents a slow run from overlapping the next
| scheduled tick; App\Services\ContactRequestService::
| expireDueForSystemSweep()'s own row-level lockForUpdate() is the
| correctness guarantee for a manual run racing the scheduled one — same
| convention as the Advertisement sweep above.
| Requires the server cron to execute `php artisan schedule:run`.
*/
Schedule::command('koolbar:expire-contact-requests')->daily()->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| Commercial Advertisement (sponsor placement) expiration sweep
|--------------------------------------------------------------------------
| Runs daily to expire active CommercialAdvertisement records whose
| ends_at has passed. See
| App\Console\Commands\ExpireCommercialAdvertisementsCommand and
| App\Services\CommercialAdvertisementService::expireDueForSystemSweep().
| withoutOverlapping() prevents a slow run from overlapping the next
| scheduled tick; CommercialAdvertisementService::
| expireDueForSystemSweep()'s own row-level lockForUpdate() is the
| correctness guarantee for a manual run racing the scheduled one — same
| convention as the Advertisement/Contact Request sweeps above.
| Requires the server cron to execute `php artisan schedule:run`.
*/
Schedule::command('koolbar:expire-commercial-advertisements')->daily()->withoutOverlapping();
