<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Gasto;
use App\Models\Venta;
use App\Models\VentaItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/**
 * Los dos reportes que un dueño de purificadora mira de verdad: cuánto
 * se vendió y cuánto quedó.
 */
class ReporteController extends Controller
{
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
