<?php

use App\Http\Middleware\AsegurarEmpresaActiva;
use App\Http\Middleware\AsegurarRol;
use App\Http\Middleware\NormalizarBooleanosDeConsulta;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Laravel ya no aplica un freno a /api por defecto: hay que pedirlo.
        $middleware->throttleApi('api');

        // «?con_saldo=true» es lo que manda cualquier cliente HTTP, pero la
        // regla `boolean` solo admite 1 y 0.
        $middleware->api(prepend: [
            NormalizarBooleanosDeConsulta::class,
        ]);

        // Sin esto, un navegador que abra una URL de la API sin sesión
        // busca una ruta llamada «login» que no existe y revienta con un
        // error 500 en vez de mandar a la pantalla de entrada.
        $middleware->redirectGuestsTo('/entrar');

        $middleware->alias([
            'empresa.activa' => AsegurarEmpresaActiva::class,
            'rol' => AsegurarRol::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
