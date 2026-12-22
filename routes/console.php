<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('tenants:send-trial-reminders')
    ->dailyAt('09:00')
    ->withoutOverlapping();

Schedule::command('reports:send-scheduled')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('billing:process-subscriptions')
    ->everyTenMinutes()
    ->withoutOverlapping();
