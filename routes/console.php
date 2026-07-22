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
Schedule::command('koolbar:expire-suspensions')->hourly();

/*
|--------------------------------------------------------------------------
| Registered Traveler expiration sweep
|--------------------------------------------------------------------------
| Runs daily to expire approved TravelerVerification records whose active
| window (flight_date + 1 grace day) has passed. See
| App\Console\Commands\ExpireTravelerVerificationsCommand.
| Requires the server cron to execute `php artisan schedule:run`.
*/
Schedule::command('koolbar:expire-traveler-verifications')->daily();
