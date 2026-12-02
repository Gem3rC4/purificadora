<?php

use Illuminate\Support\Facades\Route;

/*
 * Toda la interfaz es una sola aplicación de Vue: Laravel solo sirve el
 * documento y el router del navegador se encarga del resto. Se excluye
 * /api para que las rutas de la API sigan respondiendo JSON.
 */
Route::view('/{cualquiera?}', 'app')
    ->where('cualquiera', '^(?!api).*$')
    ->name('app');
