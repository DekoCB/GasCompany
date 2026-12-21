<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Respaldo diario de la base de datos (requiere el programador: php artisan schedule:run cada minuto).
Schedule::command('erp:backup')->dailyAt('02:00')->withoutOverlapping();
