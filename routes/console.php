<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Asignación cíclica diaria de líneas (idempotente: si ya existe la fecha, no duplica).
Schedule::command('assignments:generate')
    ->dailyAt('00:05')
    ->withoutOverlapping()
    ->onOneServer();
