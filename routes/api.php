<?php

use App\Http\Controllers\Api\V1\AsistenciaController;
use App\Http\Controllers\Api\V1\AsuetoController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BitacoraController;
use App\Http\Controllers\Api\V1\CategoriaGastoController;
use App\Http\Controllers\Api\V1\ClienteController;
use App\Http\Controllers\Api\V1\CobroController;
use App\Http\Controllers\Api\V1\CorteCajaController;
use App\Http\Controllers\Api\V1\CreditoController;
use App\Http\Controllers\Api\V1\CuentaPorPagarController;
use App\Http\Controllers\Api\V1\EmpleadoController;
use App\Http\Controllers\Api\V1\EmpresaController;
use App\Http\Controllers\Api\V1\ExportacionController;
use App\Http\Controllers\Api\V1\GarrafonController;
use App\Http\Controllers\Api\V1\GastoController;
use App\Http\Controllers\Api\V1\HoraExtraController;
use App\Http\Controllers\Api\V1\HorarioEmpleadoController;
use App\Http\Controllers\Api\V1\InicioController;
use App\Http\Controllers\Api\V1\InventarioController;
use App\Http\Controllers\Api\V1\JornadaRutaController;
use App\Http\Controllers\Api\V1\MiEmpresaController;
use App\Http\Controllers\Api\V1\PedidoController;
use App\Http\Controllers\Api\V1\PlanillaController;
use App\Http\Controllers\Api\V1\ProductoController;
use App\Http\Controllers\Api\V1\ProveedorController;
use App\Http\Controllers\Api\V1\ReporteController;
use App\Http\Controllers\Api\V1\RutaController;
use App\Http\Controllers\Api\V1\RutinaPedidoController;
use App\Http\Controllers\Api\V1\UsuarioController;
use App\Http\Controllers\Api\V1\VehiculoController;
use App\Http\Controllers\Api\V1\VentaController;
use App\Http\Controllers\Api\V1\VisitaRutaController;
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

        // Cada quien cambia la suya, sin pasar por el dueño.
        Route::put('perfil/contrasena', [AuthController::class, 'cambiarMiContrasena'])
            ->name('perfil.contrasena');

        /*
         * Catálogos. El repartidor solo los consulta (los necesita en el
         * celular para vender sin señal); darlos de alta es de oficina.
         */
        Route::apiResource('clientes', ClienteController::class)
            ->only(['index', 'show']);

        // La casa nueva que aparece en la calle: el repartidor la anota
        // ahí mismo y la oficina termina de llenarle los datos.
        Route::post('clientes/de-la-ruta', [ClienteController::class, 'crearDesdeLaRuta'])
            ->name('clientes.de-la-ruta');

        Route::apiResource('productos', ProductoController::class)
            ->only(['index', 'show']);

        /*
         * Pedidos y ventas. El repartidor sí vende y sí anota pedidos desde
         * la ruta, pero anular una venta es cosa de oficina.
         *
         * Solo puede dar de alta: las listas completas —todas las ventas
         * de la purificadora, mostrador incluido— son de oficina, y su
         * celular no las necesita porque lo que él vendió hoy le llega
         * dentro de su propia jornada.
         */
        Route::apiResource('pedidos', PedidoController::class)
            ->only(['store']);

        Route::apiResource('ventas', VentaController::class)
            ->only(['store']);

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
         * Las paradas del día: a quién ya se le pasó y a quién no. Las
         * anota el repartidor desde la calle, así que viven aquí y no
         * detrás del rol de oficina.
         */
        Route::get('jornadas/{jornada}/visitas', [VisitaRutaController::class, 'index'])
            ->name('jornadas.visitas');

        Route::post('visitas', [VisitaRutaController::class, 'store'])
            ->name('visitas.store');

        /*
         * Créditos y cobros. El repartidor cobra en la ruta; anular un
         * abono es de oficina.
         */
        Route::apiResource('cobros', CobroController::class)
            ->only(['store']);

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

        /*
         * Anotar sí; leer el libro entero no. En la lista de gastos está
         * el recibo de la luz, el alquiler y lo que se le compró al
         * proveedor: eso no tiene por qué ir en el celular de la ruta.
         */
        Route::apiResource('gastos', GastoController::class)
            ->only(['store']);

        Route::middleware('rol:admin,operador')->group(function () {
            /*
             * La cartera de toda la purificadora y las listas de ventas,
             * abonos, pedidos y gastos: informacion de oficina.
             */
            Route::get('creditos/resumen', [CreditoController::class, 'resumen'])
                ->name('creditos.resumen');

            Route::get('creditos/vencidos', [CreditoController::class, 'vencidos'])
                ->name('creditos.vencidos');

            Route::apiResource('ventas', VentaController::class)
                ->only(['index', 'show']);

            Route::apiResource('cobros', CobroController::class)
                ->only(['index', 'show']);

            Route::apiResource('gastos', GastoController::class)
                ->only(['index', 'show']);

            Route::apiResource('clientes', ClienteController::class)
                ->except(['index', 'show']);

            Route::apiResource('productos', ProductoController::class)
                ->except(['index', 'show']);

            Route::put('clientes/{cliente}/precios', [ClienteController::class, 'actualizarPrecios'])
                ->name('clientes.precios');

            Route::apiResource('pedidos', PedidoController::class)
                ->only(['index', 'show', 'update', 'destroy']);

            /*
             * Las rutinas: «a esta casa, tanto, estos días». Son de
             * oficina; el repartidor no las cambia desde la calle.
             */
            Route::get('rutinas', [RutinaPedidoController::class, 'index'])
                ->name('rutinas.index');
            Route::post('rutinas/armar', [RutinaPedidoController::class, 'armarAhora'])
                ->name('rutinas.armar');
            Route::get('clientes/{cliente}/rutina', [RutinaPedidoController::class, 'show'])
                ->name('clientes.rutina.show');
            Route::put('clientes/{cliente}/rutina', [RutinaPedidoController::class, 'guardar'])
                ->name('clientes.rutina.guardar');
            Route::delete('clientes/{cliente}/rutina', [RutinaPedidoController::class, 'destroy'])
                ->name('clientes.rutina.destroy');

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

            /*
             * A quién se le compra y cuánto se le debe. Es de oficina:
             * el repartidor anota gastos de ruta, no compras al crédito.
             */
            Route::apiResource('proveedores', ProveedorController::class)
                ->parameters(['proveedores' => 'proveedor']);

            Route::get('cuentas-por-pagar', [CuentaPorPagarController::class, 'index'])
                ->name('cuentas-por-pagar.index');
            Route::put('cuentas-por-pagar/{gasto}/pagar', [CuentaPorPagarController::class, 'pagar'])
                ->name('cuentas-por-pagar.pagar');
        });

        /*
         * Inicio y reportes: el dueño ve el negocio completo, el operador
         * no necesita el estado de resultados.
         */
        Route::middleware('rol:admin,operador')->group(function () {
            Route::get('inicio', InicioController::class)->name('inicio');

            /*
             * La caja del mostrador. La cierra quien atiende, igual que el
             * repartidor cuadra la suya al regresar.
             */
            Route::get('caja', [CorteCajaController::class, 'show'])->name('caja.show');
            Route::get('caja/historial', [CorteCajaController::class, 'index'])->name('caja.index');
            Route::put('caja/{corte}/fondo', [CorteCajaController::class, 'fondo'])->name('caja.fondo');
            Route::put('caja/{corte}/conteo', [CorteCajaController::class, 'conteo'])->name('caja.conteo');
            Route::put('caja/{corte}/cerrar', [CorteCajaController::class, 'cerrarCorte'])->name('caja.cerrar');
        });

        Route::middleware('rol:admin')->group(function () {
            Route::get('reportes/ventas', [ReporteController::class, 'ventas'])
                ->name('reportes.ventas');

            Route::get('reportes/resultado', [ReporteController::class, 'resultado'])
                ->name('reportes.resultado');

            // El corte que se imprime y se archiva a fin de semana o de mes.
            Route::get('reportes/corte', [ReporteController::class, 'corte'])
                ->name('reportes.corte');

            /*
             * La planilla: sueldo, comisión por garrafón y lo que se le
             * descuenta a cada quien. Es del dueño, no del mostrador.
             */
            Route::get('planilla', [PlanillaController::class, 'index'])->name('planilla.index');

            /*
             * La asistencia y el horario. Es lo que decide si el sueldo
             * del mes sale completo, así que es cosa del dueño.
             */
            Route::get('asistencias', [AsistenciaController::class, 'index'])
                ->name('asistencias.index');
            Route::post('asistencias', [AsistenciaController::class, 'store'])
                ->name('asistencias.store');
            Route::delete('asistencias/{asistencia}', [AsistenciaController::class, 'destroy'])
                ->name('asistencias.destroy');

            /*
             * El calendario de asuetos y las horas extra: los dos días
             * que se pagan distinto. El domingo no está aquí porque en
             * la purificadora se descansa entre semana y el domingo es
             * un día corriente.
             */
            Route::get('asuetos', [AsuetoController::class, 'index'])->name('asuetos.index');
            Route::post('asuetos', [AsuetoController::class, 'store'])->name('asuetos.store');
            Route::post('asuetos/de-guatemala', [AsuetoController::class, 'deGuatemala'])
                ->name('asuetos.de-guatemala');
            Route::put('asuetos/{asueto}', [AsuetoController::class, 'update'])->name('asuetos.update');
            Route::delete('asuetos/{asueto}', [AsuetoController::class, 'destroy'])
                ->name('asuetos.destroy');

            Route::get('horas-extra', [HoraExtraController::class, 'index'])->name('horas-extra.index');
            Route::post('horas-extra', [HoraExtraController::class, 'store'])->name('horas-extra.store');
            Route::delete('horas-extra/{horaExtra}', [HoraExtraController::class, 'destroy'])
                ->name('horas-extra.destroy');

            Route::get('empleados/{empleado}/horario', [HorarioEmpleadoController::class, 'show'])
                ->name('empleados.horario.show');
            Route::put('empleados/{empleado}/horario', [HorarioEmpleadoController::class, 'guardar'])
                ->name('empleados.horario.guardar');
            Route::post('planilla/descuentos', [PlanillaController::class, 'guardarDescuento'])
                ->name('planilla.descuentos.store');
            Route::put('planilla/descuentos/{descuento}', [PlanillaController::class, 'cambiarDescuento'])
                ->name('planilla.descuentos.update');

            // Lo mismo, pero en hoja de cálculo para el contador.
            Route::get('exportar/ventas', [ExportacionController::class, 'ventas'])
                ->name('exportar.ventas');
            Route::get('exportar/gastos', [ExportacionController::class, 'gastos'])
                ->name('exportar.gastos');
            Route::get('exportar/cobros', [ExportacionController::class, 'cobros'])
                ->name('exportar.cobros');
            // La lista de quién debe, para imprimirla y salir a cobrar.
            Route::get('exportar/cartera', [ExportacionController::class, 'cartera'])
                ->name('exportar.cartera');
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

            // Quién cambió qué: se consulta, no se escribe a mano.
            Route::get('bitacora', [BitacoraController::class, 'index'])->name('bitacora.index');
            Route::get('bitacora/filtros', [BitacoraController::class, 'filtros'])->name('bitacora.filtros');

            Route::get('mi-empresa', [MiEmpresaController::class, 'show'])->name('mi-empresa.show');
            Route::put('mi-empresa', [MiEmpresaController::class, 'update'])->name('mi-empresa.update');
        });

        // Reabrir una caja ya firmada es solo del dueño.
        Route::middleware('rol:admin')
            ->put('caja/{corte}/reabrir', [CorteCajaController::class, 'reabrir'])
            ->name('caja.reabrir');

        // Reabrir un cuadre ya firmado es solo del dueño.
        Route::middleware('rol:admin')
            ->put('jornadas/{jornada}/reabrir', [JornadaRutaController::class, 'reabrir'])
            ->name('jornadas.reabrir');
    });
});
