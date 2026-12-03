<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
 * Un respaldo cada noche, antes de que empiece el día siguiente. Lo que
 * se perdería sin esto es la cartera: quién le debe cuánto, y cuántos
 * garrafones tiene prestados cada cliente.
 */
Schedule::command('respaldo:crear')
    ->dailyAt('23:30')
    ->withoutOverlapping()
    ->onOneServer();
