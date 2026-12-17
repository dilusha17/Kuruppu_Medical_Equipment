<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Needs one cron job on the server: * * * * * php artisan schedule:run
Schedule::command('reminders:send')->dailyAt('09:00')->timezone('Asia/Colombo')->withoutOverlapping();
