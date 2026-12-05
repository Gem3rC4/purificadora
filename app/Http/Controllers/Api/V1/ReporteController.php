<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\EmpresaResource;
use App\Http\Resources\V1\GastoResource;
use App\Models\AbonoGasto;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Gasto;
use App\Models\JornadaRuta;
use App\Models\MovimientoGarrafon;
use App\Models\Venta;
use App\Models\VentaItem;
use App\Models\VisitaRuta;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Los dos reportes que un dueño de purificadora mira de verdad: cuánto
 * se vendió y cuánto quedó.
 */
class ReporteController extends Controller
{
    /**
     * El corte del periodo, para imprimir y archivar.
     *
     * Trae de un solo golpe todo lo que lleva una hoja de corte —lo que
     * se vendió, lo que entró de cobros y cada gasto con su fecha— porque
     * se firma y se guarda en físico, y una hoja a la que le falta un
     * gasto no sirve para cuadrar la caja.
     */
    /**
     * Cuántas casas se atendieron y cuántas no, por ruta.
     *
     * @return array<string, mixed>
     */
    private function paradas(Carbon $desde, Carbon $hasta): array
    {
        $visitas = fn () => VisitaRuta::query()
            ->join('jornadas_ruta', 'jornadas_ruta.id', '=', 'visitas_ruta.jornada_ruta_id')
            ->whereDate('jornadas_ruta.fecha', '>=', $desde)
            ->whereDate('jornadas_ruta.fecha', '<=', $hasta)
            ->where('jornadas_ruta.estado', '!=', JornadaRuta::ESTADO_ANULADA);

        $porResultado = $visitas()
            ->selectRaw('visitas_ruta.resultado, COUNT(*) as cuantas')
            ->groupBy('visitas_ruta.resultado')
            ->pluck('cuantas', 'resultado');

        $porRuta = $visitas()
            ->leftJoin('rutas', 'rutas.id', '=', 'jornadas_ruta.ruta_id')
            ->selectRaw(
                "COALESCE(rutas.nombre, 'Sin ruta') as ruta,
                 COUNT(*) as paradas,
                 COUNT(*) FILTER (WHERE visitas_ruta.resultado = ?) as atendidas",
                [VisitaRuta::RESULTADO_VISITADO],
            )
            ->groupBy('ruta')
            ->orderByDesc('paradas')
            ->get()
            ->map(fn ($fila) => [
                'ruta' => $fila->ruta,
                'paradas' => (int) $fila->paradas,
                'atendidas' => (int) $fila->atendidas,
                'sin_atender' => (int) $fila->paradas - (int) $fila->atendidas,
            ]);

        return [
            'total' => (int) $porResultado->sum(),
            'atendidas' => (int) ($porResultado[VisitaRuta::RESULTADO_VISITADO] ?? 0),
            'no_estaba' => (int) ($porResultado[VisitaRuta::RESULTADO_NO_ESTABA] ?? 0),
            'no_quiso' => (int) ($porResultado[VisitaRuta::RESULTADO_NO_QUISO] ?? 0),
            'otro' => (int) ($porResultado[VisitaRuta::RESULTADO_OTRO] ?? 0),
            'por_ruta' => $porRuta,
        ];
    }

    public function corte(Request $request): JsonResponse
    {
        [$desde, $hasta] = $this->periodo($request);

        // Un corte es de una semana o de un mes. Sin tope, alguien pide
        // diez años y la consulta se queda colgada.
        if ($desde->diffInDays($hasta) > 366) {
            return response()->json([
                'message' => 'El corte es de un año como máximo. Acorte las fechas.',
                'errors' => ['hasta' => ['El corte es de un año como máximo.']],
            ], 422);
        }

        $ventas = fn () => Venta::activas()
            ->whereDate('ventas.fecha_hora', '>=', $desde)
            ->whereDate('ventas.fecha_hora', '<=', $hasta);

        $costo = round((float) VentaItem::query()
            ->whereIn('venta_id', $ventas()->select('ventas.id'))
            ->selectRaw('COALESCE(SUM(cantidad * costo_unitario), 0) as total')
            ->value('total'), 2);

        $gastos = fn () => Gasto::query()
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta);

        $ingresos = round((float) $ventas()->sum('total'), 2);
        $totalGastos = round((float) $gastos()->sum('monto'), 2);

        /*
         * Lo que de verdad salió de la caja en el periodo.
         *
         * No es lo mismo que el total de gastos: lo que se compró al
         * crédito y todavía no se paga se anota el día de la compra,
         * pero el dinero sigue adentro. Contarlo aquí haría aparecer un
         * faltante que nadie se robó.
         */
        $gastosPagados = round(
            (float) Gasto::query()
                ->where('al_credito', false)
                ->whereDate(DB::raw('coalesce(fecha_pago, fecha)'), '>=', $desde)
                ->whereDate(DB::raw('coalesce(fecha_pago, fecha)'), '<=', $hasta)
                ->sum('monto')
            // Lo comprado al crédito sale de la caja por abonos: lo que
            // se le dio al proveedor ese día, no el monto de la compra.
            + (float) AbonoGasto::query()
                ->whereDate('fecha', '>=', $desde)
                ->whereDate('fecha', '<=', $hasta)
                ->sum('monto'),
            2,
        );

        // Lo comprado en el periodo que todavía se debe.
        $gastosAlCredito = round((float) $gastos()
            ->where('al_credito', true)
            ->get()
            ->sum(fn (Gasto $gasto) => $gasto->saldo()), 2);
        $contado = round((float) $ventas()->sum('monto_contado'), 2);
        $alCredito = round((float) $ventas()->sum('monto_credito'), 2);

        $cobrado = round((float) Cobro::query()
            ->where('estado', 'activo')
            ->whereDate('fecha_hora', '>=', $desde)
            ->whereDate('fecha_hora', '<=', $hasta)
            ->sum('monto'), 2);

        // El depósito del envase no es venta: es dinero del cliente que
        // está en la caja de uno. Entra y sale de la caja, pero no entra
        // en la ganancia.
        $depositos = fn () => MovimientoGarrafon::query()
            ->whereDate('fecha_hora', '>=', $desde)
            ->whereDate('fecha_hora', '<=', $hasta);

        $depositoRecibido = round((float) $depositos()->where('monto_deposito', '>', 0)->sum('monto_deposito'), 2);
        $depositoDevuelto = round(abs((float) $depositos()->where('monto_deposito', '<', 0)->sum('monto_deposito')), 2);

        $margen = round($ingresos - $costo, 2);

        return response()->json([
            // Sin envolver en «data»: esta respuesta es una hoja entera,
            // no un recurso suelto.
            'empresa' => EmpresaResource::make($request->user()->empresa)->resolve($request),
            'periodo' => [
                'desde' => $desde->toDateString(),
                'hasta' => $hasta->toDateString(),
                'dias' => $desde->diffInDays($hasta) + 1,
            ],

            'ventas' => [
                'totales' => [
                    'ventas' => $ingresos,
                    'contado' => $contado,
                    'credito' => $alCredito,
                    'descuentos' => round((float) $ventas()->sum('descuento'), 2),
                    'numero_de_ventas' => $ventas()->count(),
                ],
                'por_dia' => $this->agrupar('dia', $ventas()),
                'por_producto' => $this->agrupar('producto', $ventas()),
                'por_ruta' => $this->agrupar('ruta', $ventas()),
            ],

            'gastos' => [
                'total' => $totalGastos,
                // De ese total, lo que todavía se le debe a alguien.
                'al_credito_pendiente' => $gastosAlCredito,
                'por_categoria' => $gastos()
                    ->leftJoin('categorias_gasto', 'categorias_gasto.id', '=', 'gastos.categoria_gasto_id')
                    ->selectRaw("COALESCE(categorias_gasto.nombre, 'Sin categoría') as categoria, COUNT(*) as cuantos, SUM(gastos.monto) as total")
                    ->groupBy('categoria')
                    ->orderByDesc('total')
                    ->get()
                    ->map(fn ($fila) => [
                        'categoria' => $fila->categoria,
                        'cuantos' => (int) $fila->cuantos,
                        'total' => round((float) $fila->total, 2),
                    ]),
                // Cada gasto, uno por uno: es lo que se revisa contra los
                // recibos al cuadrar el mes.
                'detalle' => GastoResource::collection(
                    $gastos()
                        ->with(['categoria', 'proveedor', 'empleado', 'vehiculo'])
                        ->orderBy('fecha')
                        ->orderBy('id')
                        ->get(),
                )->resolve($request),
            ],

            'dinero' => [
                'entro_de_contado' => $contado,
                'entro_de_cobros' => $cobrado,
                'entro_de_depositos' => $depositoRecibido,
                'entro_en_total' => round($contado + $cobrado + $depositoRecibido, 2),
                'salio_en_gastos' => $gastosPagados,
                'salio_en_depositos' => $depositoDevuelto,
                'quedo_en_caja' => round(
                    $contado + $cobrado + $depositoRecibido - $gastosPagados - $depositoDevuelto,
                    2,
                ),
            ],

            /*
             * Las paradas del periodo. El dinero dice cuánto entró; esto
             * dice por qué: si el camión salió poco, o si salió y no
             * encontró a nadie en la casa.
             */
            'paradas' => $this->paradas($desde, $hasta),

            'depositos' => [
                'recibido' => $depositoRecibido,
                'devuelto' => $depositoDevuelto,
                // Lo que habría que devolver si hoy todos entregaran sus
                // garrafones: es deuda, no ganancia.
                'en_garantia' => round((float) Cliente::sum('deposito_en_garantia'), 2),
            ],

            'resultado' => [
                'ingresos' => $ingresos,
                'costo_del_producto' => $costo,
                'margen_bruto' => $margen,
                'gastos' => $totalGastos,
                'ganancia' => round($margen - $totalGastos, 2),
            ],
        ]);
    }

    /** Ventas del periodo, agrupadas como se quiera mirar. */
    public function ventas(Request $request): JsonResponse
    {
        [$desde, $hasta] = $this->periodo($request);

        $validado = $request->validate([
            'agrupar' => ['nullable', Rule::in(['dia', 'producto', 'cliente', 'ruta', 'forma_pago'])],
        ]);

        // Las columnas van calificadas: al agrupar por ruta o por cliente
        // la consulta lleva JOIN y los nombres sueltos se vuelven ambiguos.
        $base = fn () => Venta::activas()
            ->whereDate('ventas.fecha_hora', '>=', $desde)
            ->whereDate('ventas.fecha_hora', '<=', $hasta);

        $totales = [
            'ventas' => round((float) $base()->sum('total'), 2),
            'contado' => round((float) $base()->sum('monto_contado'), 2),
            'credito' => round((float) $base()->sum('monto_credito'), 2),
            'descuentos' => round((float) $base()->sum('descuento'), 2),
            'numero_de_ventas' => $base()->count(),
        ];

        return response()->json([
            'periodo' => ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()],
            'totales' => $totales,
            'detalle' => $this->agrupar($validado['agrupar'] ?? 'dia', $base()),
        ]);
    }

    /**
     * Cuánto se vendió, cuánto costó el producto, cuánto se gastó y
     * cuánto quedó. Es la pregunta de fin de mes.
     */
    public function resultado(Request $request): JsonResponse
    {
        [$desde, $hasta] = $this->periodo($request);

        $ventas = Venta::activas()
            ->whereDate('ventas.fecha_hora', '>=', $desde)
            ->whereDate('ventas.fecha_hora', '<=', $hasta);

        $ingresos = round((float) $ventas->clone()->sum('total'), 2);

        // Costo del producto vendido, con el costo congelado en cada línea
        // al momento de venderla.
        $costo = round((float) VentaItem::query()
            ->whereIn('venta_id', $ventas->clone()->select('ventas.id'))
            ->selectRaw('COALESCE(SUM(cantidad * costo_unitario), 0) as total')
            ->value('total'), 2);

        $gastos = Gasto::query()
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta);

        $totalGastos = round((float) $gastos->clone()->sum('monto'), 2);

        $porCategoria = $gastos->clone()
            ->leftJoin('categorias_gasto', 'categorias_gasto.id', '=', 'gastos.categoria_gasto_id')
            ->selectRaw("COALESCE(categorias_gasto.nombre, 'Sin categoría') as categoria, SUM(gastos.monto) as total")
            ->groupBy('categoria')
            ->orderByDesc('total')
            ->get()
            ->map(fn ($fila) => [
                'categoria' => $fila->categoria,
                'total' => round((float) $fila->total, 2),
            ]);

        // El depósito del envase no es venta: es dinero del cliente que
        // está en la caja de uno. Entra y sale de la caja, pero no entra
        // en la ganancia.
        $depositos = fn () => MovimientoGarrafon::query()
            ->whereDate('fecha_hora', '>=', $desde)
            ->whereDate('fecha_hora', '<=', $hasta);

        $depositoRecibido = round((float) $depositos()->where('monto_deposito', '>', 0)->sum('monto_deposito'), 2);
        $depositoDevuelto = round(abs((float) $depositos()->where('monto_deposito', '<', 0)->sum('monto_deposito')), 2);

        $margen = round($ingresos - $costo, 2);

        return response()->json([
            'periodo' => ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()],
            'resultado' => [
                'ingresos' => $ingresos,
                'costo_del_producto' => $costo,
                'margen_bruto' => $margen,
                'gastos' => $totalGastos,
                'ganancia' => round($margen - $totalGastos, 2),
                'cobrado_en_efectivo' => round((float) $ventas->clone()->sum('monto_contado'), 2),
                'quedo_al_credito' => round((float) $ventas->clone()->sum('monto_credito'), 2),
            ],
            'gastos_por_categoria' => $porCategoria,
        ]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodo(Request $request): array
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        // Por defecto, el mes en curso.
        return [
            isset($validado['desde']) ? Carbon::parse($validado['desde']) : today()->startOfMonth(),
            isset($validado['hasta']) ? Carbon::parse($validado['hasta']) : today(),
        ];
    }

    /**
     * @param  Builder<Venta>  $ventas
     * @return Collection<int, array<string, mixed>>
     */
    private function agrupar(string $agrupar, $ventas)
    {
        if ($agrupar === 'producto') {
            return VentaItem::query()
                ->join('productos', 'productos.id', '=', 'venta_items.producto_id')
                ->whereIn('venta_id', $ventas->select('ventas.id'))
                ->selectRaw('productos.nombre as etiqueta, SUM(venta_items.cantidad) as cantidad, SUM(venta_items.importe) as total')
                ->groupBy('productos.nombre')
                ->orderByDesc('total')
                ->get()
                ->map(fn ($f) => [
                    'etiqueta' => $f->etiqueta,
                    'cantidad' => (int) $f->cantidad,
                    'total' => round((float) $f->total, 2),
                ]);
        }

        $consulta = match ($agrupar) {
            'cliente' => $ventas
                ->leftJoin('clientes', 'clientes.id', '=', 'ventas.cliente_id')
                ->selectRaw("COALESCE(clientes.nombre, 'Mostrador') as etiqueta, COUNT(*) as cantidad, SUM(ventas.total) as total")
                ->groupBy('etiqueta'),
            'ruta' => $ventas
                ->leftJoin('jornadas_ruta', 'jornadas_ruta.id', '=', 'ventas.jornada_ruta_id')
                ->leftJoin('rutas', 'rutas.id', '=', 'jornadas_ruta.ruta_id')
                ->selectRaw("COALESCE(rutas.nombre, 'Planta') as etiqueta, COUNT(*) as cantidad, SUM(ventas.total) as total")
                ->groupBy('etiqueta'),
            'forma_pago' => $ventas
                ->selectRaw('ventas.forma_pago as etiqueta, COUNT(*) as cantidad, SUM(ventas.total) as total')
                ->groupBy('ventas.forma_pago'),
            default => $ventas
                ->selectRaw('DATE(ventas.fecha_hora) as etiqueta, COUNT(*) as cantidad, SUM(ventas.total) as total')
                ->groupBy('etiqueta'),
        };

        return $consulta
            ->orderBy('etiqueta')
            ->get()
            ->map(fn ($f) => [
                'etiqueta' => (string) $f->etiqueta,
                'cantidad' => (int) $f->cantidad,
                'total' => round((float) $f->total, 2),
            ]);
    }
}
