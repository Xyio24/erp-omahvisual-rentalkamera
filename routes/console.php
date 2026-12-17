<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Booking online yang lewat batas bayar dilepas jadwalnya (juga dicek setiap kali ketersediaan katalog dihitung).
Schedule::command('app:expire-online-bookings')->everyFiveMinutes()->withoutOverlapping();
