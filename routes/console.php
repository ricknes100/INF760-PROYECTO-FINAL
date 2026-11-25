<?php

use App\Support\AssignmentSchedule;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Asignación cíclica diaria de líneas (idempotente: si ya existe la fecha, no duplica).
// La hora sale de ASSIGNMENT_TIME (HH:MM, por defecto 00:05) y se interpreta en la zona de la app.
Schedule::command('assignments:generate')
    ->dailyAt(AssignmentSchedule::time())
    ->timezone(config('app.timezone'))
    ->withoutOverlapping()
    ->onOneServer();
