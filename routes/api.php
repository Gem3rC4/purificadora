<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ClienteController;
use App\Http\Controllers\Api\V1\ProductoController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('login');

    Route::middleware(['auth:sanctum', 'empresa.activa'])->group(function () {
        Route::get('perfil', [AuthController::class, 'perfil'])->name('perfil');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');

        /*
         * Catálogos. El repartidor solo los consulta (los necesita en el
         * celular para vender sin señal); darlos de alta es de oficina.
         */
        Route::apiResource('clientes', ClienteController::class)
            ->only(['index', 'show']);

        Route::apiResource('productos', ProductoController::class)
            ->only(['index', 'show']);

        Route::middleware('rol:admin,operador')->group(function () {
            Route::apiResource('clientes', ClienteController::class)
                ->except(['index', 'show']);

            Route::apiResource('productos', ProductoController::class)
                ->except(['index', 'show']);

            Route::put('clientes/{cliente}/precios', [ClienteController::class, 'actualizarPrecios'])
                ->name('clientes.precios');
        });
    });
});
