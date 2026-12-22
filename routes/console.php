<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Weekly business summary. The command itself checks each brand's chosen day,
// so running it daily is safe and cheap.
Schedule::command('digest:send')->dailyAt('8:00');

// Competitor prices. Each watch has its own timing, so most hourly runs do little.
Schedule::command('competitors:check')->hourly()->withoutOverlapping(60);

// Recover missed subscription webhooks and expire completed API periods.
Schedule::command('api-subscriptions:sync')->hourly()->withoutOverlapping(60);
