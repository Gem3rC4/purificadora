<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoriaGastoController;
use App\Http\Controllers\Api\V1\ClienteController;
use App\Http\Controllers\Api\V1\CobroController;
use App\Http\Controllers\Api\V1\CreditoController;
use App\Http\Controllers\Api\V1\EmpleadoController;
use App\Http\Controllers\Api\V1\EmpresaController;
use App\Http\Controllers\Api\V1\GarrafonController;
use App\Http\Controllers\Api\V1\GastoController;
use App\Http\Controllers\Api\V1\InicioController;
use App\Http\Controllers\Api\V1\InventarioController;
use App\Http\Controllers\Api\V1\JornadaRutaController;
use App\Http\Controllers\Api\V1\MiEmpresaController;
use App\Http\Controllers\Api\V1\PedidoController;
use App\Http\Controllers\Api\V1\ProductoController;
use App\Http\Controllers\Api\V1\ReporteController;
use App\Http\Controllers\Api\V1\RutaController;
use App\Http\Controllers\Api\V1\UsuarioController;
use App\Http\Controllers\Api\V1\VehiculoController;
use App\Http\Controllers\Api\V1\VentaController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function () {
    Route::post('login', [AuthController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('login');

    Route::middleware(['auth:sanctum', 'empresa.activa'])->group(function () {
        Route::get('perfil', [AuthController::class, 'perfil'])->name('perfil');

        // El superadministrador no pertenece a ninguna purificadora: elige
        // en cuál trabaja mandando su id en la cabecera X-Empresa.
        Route::middleware('rol:superadmin')
            ->get('empresas', [EmpresaController::class, 'index'])
            ->name('empresas.index');
        Route::post('logout', [AuthController::class, 'logout'])->name('logout');

        /*
         * Catálogos. El repartidor solo los consulta (los necesita en el
         * celular para vender sin señal); darlos de alta es de oficina.
         */
        Route::apiResource('clientes', ClienteController::class)
            ->only(['index', 'show']);

        Route::apiResource('productos', ProductoController::class)
            ->only(['index', 'show']);

        /*
         * Pedidos y ventas. El repartidor sí vende y sí anota pedidos desde
         * la ruta, pero anular una venta es cosa de oficina.
         */
        Route::apiResource('pedidos', PedidoController::class)
            ->only(['index', 'show', 'store']);

        Route::apiResource('ventas', VentaController::class)
            ->only(['index', 'show', 'store']);

        /*
         * Rutas del día. El repartidor consulta la suya y registra el
         * regreso con el conteo de efectivo; cargar el camión y cerrar el
         * cuadre son de oficina.
         */
        Route::apiResource('rutas', RutaController::class)->only(['index', 'show']);
        Route::apiResource('vehiculos', VehiculoController::class)->only(['index', 'show']);
        Route::apiResource('empleados', EmpleadoController::class)->only(['index', 'show']);

        Route::apiResource('jornadas', JornadaRutaController::class)
            ->only(['index', 'show'])
            ->parameters(['jornadas' => 'jornada']);

        Route::put('jornadas/{jornada}/regreso', [JornadaRutaController::class, 'regreso'])
            ->name('jornadas.regreso');

        /*
         * Créditos y cobros. El repartidor cobra en la ruta; anular un
         * abono es de oficina.
         */
        Route::apiResource('cobros', CobroController::class)
            ->only(['index', 'show', 'store']);

        Route::get('creditos/resumen', [CreditoController::class, 'resumen'])
            ->name('creditos.resumen');

        Route::get('creditos/vencidos', [CreditoController::class, 'vencidos'])
            ->name('creditos.vencidos');

        Route::get('clientes/{cliente}/estado-cuenta', [CreditoController::class, 'estadoCuenta'])
            ->name('clientes.estado-cuenta');

        /*
         * Inventario de planta: la bodega solo bajaba con las ventas y
         * las cargas, así que hacía falta por dónde entrara lo producido.
         */
        Route::get('inventario/existencias', [InventarioController::class, 'existencias'])
            ->name('inventario.existencias');

        Route::get('inventario/resumen', [InventarioController::class, 'resumen'])
            ->name('inventario.resumen');

        Route::get('inventario/movimientos', [InventarioController::class, 'movimientos'])
            ->name('inventario.movimientos');

        /*
         * Garrafones prestados. El repartidor también registra devoluciones:
         * muchas veces el cliente le entrega vacíos sin comprarle nada.
         */
        Route::get('garrafones/resumen', [GarrafonController::class, 'resumen'])
            ->name('garrafones.resumen');

        Route::get('garrafones/prestados', [GarrafonController::class, 'prestados'])
            ->name('garrafones.prestados');

        Route::get('garrafones/flujo', [GarrafonController::class, 'flujo'])
            ->name('garrafones.flujo');

        Route::get('clientes/{cliente}/garrafones', [GarrafonController::class, 'movimientos'])
            ->name('clientes.garrafones');

        Route::post('garrafones/movimientos', [GarrafonController::class, 'store'])
            ->name('garrafones.movimientos');

        /*
         * Gastos. El repartidor anota los de la ruta (combustible, un
         * repuesto); el resto es de oficina.
         */
        Route::apiResource('categorias-gasto', CategoriaGastoController::class)
            ->only(['index'])
            ->parameters(['categorias-gasto' => 'categoria']);

        Route::apiResource('gastos', GastoController::class)
            ->only(['index', 'show', 'store']);

        Route::middleware('rol:admin,operador')->group(function () {
            Route::apiResource('clientes', ClienteController::class)
                ->except(['index', 'show']);

            Route::apiResource('productos', ProductoController::class)
                ->except(['index', 'show']);

            Route::put('clientes/{cliente}/precios', [ClienteController::class, 'actualizarPrecios'])
                ->name('clientes.precios');

            Route::apiResource('pedidos', PedidoController::class)
                ->only(['update', 'destroy']);

            Route::put('pedidos/{pedido}/asignar', [PedidoController::class, 'asignar'])
                ->name('pedidos.asignar');

            Route::put('pedidos/{pedido}/cancelar', [PedidoController::class, 'cancelar'])
                ->name('pedidos.cancelar');

            Route::put('ventas/{venta}/anular', [VentaController::class, 'anular'])
                ->name('ventas.anular');

            Route::apiResource('rutas', RutaController::class)->except(['index', 'show']);
            Route::apiResource('vehiculos', VehiculoController::class)->except(['index', 'show']);
            Route::apiResource('empleados', EmpleadoController::class)->except(['index', 'show']);

            Route::apiResource('jornadas', JornadaRutaController::class)
                ->only(['store'])
                ->parameters(['jornadas' => 'jornada']);

            Route::put('jornadas/{jornada}/recargar', [JornadaRutaController::class, 'recargar'])
                ->name('jornadas.recargar');

            Route::put('jornadas/{jornada}/cerrar', [JornadaRutaController::class, 'cerrar'])
                ->name('jornadas.cerrar');

            Route::put('jornadas/{jornada}/anular', [JornadaRutaController::class, 'anular'])
                ->name('jornadas.anular');

            Route::put('cobros/{cobro}/anular', [CobroController::class, 'anular'])
                ->name('cobros.anular');

            Route::post('inventario/movimientos', [InventarioController::class, 'store'])
                ->name('inventario.movimientos.store');

            Route::apiResource('categorias-gasto', CategoriaGastoController::class)
                ->only(['store', 'update', 'destroy'])
                ->parameters(['categorias-gasto' => 'categoria']);

            Route::apiResource('gastos', GastoController::class)
                ->only(['update', 'destroy']);
        });

        /*
         * Inicio y reportes: el dueño ve el negocio completo, el operador
         * no necesita el estado de resultados.
         */
        Route::middleware('rol:admin,operador')->group(function () {
            Route::get('inicio', InicioController::class)->name('inicio');
        });

        Route::middleware('rol:admin')->group(function () {
            Route::get('reportes/ventas', [ReporteController::class, 'ventas'])
                ->name('reportes.ventas');

            Route::get('reportes/resultado', [ReporteController::class, 'resultado'])
                ->name('reportes.resultado');

            // El corte que se imprime y se archiva a fin de semana o de mes.
            Route::get('reportes/corte', [ReporteController::class, 'corte'])
                ->name('reportes.corte');
        });

        /*
         * Configuración de la purificadora. Las cuentas y los datos de la
         * empresa son cosa del dueño, no del mostrador.
         */
        Route::middleware('rol:admin')->group(function () {
            Route::apiResource('usuarios', UsuarioController::class)
                ->parameters(['usuarios' => 'usuario']);

            Route::put('usuarios/{usuario}/contrasena', [UsuarioController::class, 'cambiarContrasena'])
                ->name('usuarios.contrasena');

            Route::get('mi-empresa', [MiEmpresaController::class, 'show'])->name('mi-empresa.show');
            Route::put('mi-empresa', [MiEmpresaController::class, 'update'])->name('mi-empresa.update');
        });

        // Reabrir un cuadre ya firmado es solo del dueño.
        Route::middleware('rol:admin')
            ->put('jornadas/{jornada}/reabrir', [JornadaRutaController::class, 'reabrir'])
            ->name('jornadas.reabrir');
    });
});
