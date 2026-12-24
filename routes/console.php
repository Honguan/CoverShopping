<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('shopping:prune-guest-data')->daily()->onOneServer();
Schedule::command('shopping:cancel-expired-orders')->everyFiveMinutes()->withoutOverlapping()->onOneServer();

Artisan::command('about:covershopping', function () {
    $this->info('CoverShopping modern commerce application.');
});
