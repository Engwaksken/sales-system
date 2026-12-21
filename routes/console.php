<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Catch-up for the accounting software links (QuickBooks, Zoho Books, Sage, Tally).
// Needs the server cron: * * * * * php artisan schedule:run
Schedule::command('accounting:sync')->everyTenMinutes()->withoutOverlapping();
