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

/*
 * Los pedidos de rutina del día, antes de que en la planta decidan qué
 * sube a cada camión. Si corre dos veces no duplica nada.
 */
Schedule::command('pedidos:rutina')
    ->dailyAt('05:00')
    ->withoutOverlapping()
    ->onOneServer();
