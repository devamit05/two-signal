<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
| Deal price feeds (LEGO / John Lewis / Zavvi).
| Requires system cron: * * * * * php artisan schedule:run
*/
Schedule::command('deals:fetch')
    ->twiceDaily(8, 20)
    ->withoutOverlapping(120)
    ->appendOutputTo(storage_path('logs/deals-fetch.log'));

Schedule::command('credits:sync-transactions')
    ->dailyAt('12:00')
    ->timezone(config('subscriber_points.sync_timezone', 'Europe/London'))
    ->withoutOverlapping(120)
    ->appendOutputTo(storage_path('logs/credit-transactions.log'));

Schedule::command('points:dispatch-pending')
    ->dailyAt(sprintf('%02d:00', (int) config('subscriber_points.dispatch_hour', 9)))
    ->withoutOverlapping(120)
    ->appendOutputTo(storage_path('logs/points-dispatch.log'));

Schedule::command('onesignal:mirror-subscriptions --incremental')
    ->hourly()
    ->withoutOverlapping(600)
    ->appendOutputTo(storage_path('logs/onesignal-mirror.log'));

Schedule::command('subscriptions:deliver-events')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->appendOutputTo(storage_path('logs/subscription-events.log'));

Schedule::command('revenuecat:process-webhook-events')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->appendOutputTo(storage_path('logs/revenuecat-webhooks.log'));

Schedule::command('journeys:run')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->appendOutputTo(storage_path('logs/journeys.log'));

Schedule::command('subscriptions:scan-ending-soon')
    ->hourly()
    ->withoutOverlapping(30)
    ->appendOutputTo(storage_path('logs/subscription-events.log'));

Schedule::command('subscriptions:reconcile')
    ->dailyAt('06:00')
    ->timezone('Europe/London')
    ->withoutOverlapping(120)
    ->appendOutputTo(storage_path('logs/subscription-reconcile.log'));
