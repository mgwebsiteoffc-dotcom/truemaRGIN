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
