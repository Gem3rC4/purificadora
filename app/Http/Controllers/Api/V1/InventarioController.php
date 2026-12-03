<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\RegistrarMovimientoInventarioRequest;
use App\Http\Resources\V1\MovimientoInventarioResource;
use App\Http\Resources\V1\ProductoResource;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Services\Inventario\RegistrarMovimientoInventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * La bodega: lo que se produce, lo que se compra y lo que se pierde.
 *
 * Las ventas y las cargas de camión mueven la existencia por su cuenta;
 * aquí se registra lo demás, que es lo que hace que la cuenta cierre.
 */
class InventarioController extends Controller
{
    /** Qué hay en bodega hoy, y qué está por acabarse. */
    public function existencias(): AnonymousResourceCollection
    {
        $productos = Producto::where('controla_existencia', true)
            ->where('activo', true)
            ->orderByRaw("CASE WHEN tipo = 'garrafon' THEN 0 ELSE 1 END")
            ->orderBy('nombre')
            ->get();

        return ProductoResource::collection($productos);
    }

    /** El kardex: de dónde salió y a dónde fue cada unidad. */
    public function movimientos(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'producto_id' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::in([
                MovimientoInventario::TIPO_PRODUCCION,
                MovimientoInventario::TIPO_COMPRA,
                MovimientoInventario::TIPO_SALIDA_RUTA,
                MovimientoInventario::TIPO_RETORNO_RUTA,
                MovimientoInventario::TIPO_VENTA_PLANTA,
                MovimientoInventario::TIPO_MERMA,
                MovimientoInventario::TIPO_AJUSTE,
            ])],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $movimientos = MovimientoInventario::query()
            ->with('producto')
            ->when($validado['producto_id'] ?? null, fn ($q, $id) => $q->where('producto_id', $id))
            ->when($validado['tipo'] ?? null, fn ($q, $t) => $q->where('tipo', $t))
            ->when($validado['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha_hora', '>=', $d))
            ->when($validado['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha_hora', '<=', $h))
            ->orderByDesc('fecha_hora')
            ->orderByDesc('id')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return MovimientoInventarioResource::collection($movimientos);
    }

    public function store(
        RegistrarMovimientoInventarioRequest $request,
        RegistrarMovimientoInventario $registrar,
    ): JsonResponse {
        $movimiento = $registrar($request->validated(), $request->user());

        return (new MovimientoInventarioResource($movimiento))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * Cuánto entró y cuánto salió en el periodo, para entender si la
     * bodega baja porque se vende o porque se pierde.
     */
    public function resumen(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'producto_id' => ['nullable', 'integer'],
        ]);

        $desde = $validado['desde'] ?? today()->startOfMonth()->toDateString();
        $hasta = $validado['hasta'] ?? today()->toDateString();

        $porTipo = MovimientoInventario::query()
            ->whereDate('fecha_hora', '>=', $desde)
            ->whereDate('fecha_hora', '<=', $hasta)
            ->when($validado['producto_id'] ?? null, fn ($q, $id) => $q->where('producto_id', $id))
            ->selectRaw('tipo, SUM(ABS(cantidad)) as total')
            ->groupBy('tipo')
            ->pluck('total', 'tipo');

        $bajoMinimo = Producto::where('controla_existencia', true)
            ->where('activo', true)
            ->where('existencia_minima', '>', 0)
            ->whereColumn('existencia', '<=', 'existencia_minima')
            ->count();

        $enNegativo = Producto::where('controla_existencia', true)
            ->where('existencia', '<', 0)
            ->count();

        return response()->json([
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'data' => [
                'producido' => (float) ($porTipo[MovimientoInventario::TIPO_PRODUCCION] ?? 0),
                'comprado' => (float) ($porTipo[MovimientoInventario::TIPO_COMPRA] ?? 0),
                'vendido_en_planta' => (float) ($porTipo[MovimientoInventario::TIPO_VENTA_PLANTA] ?? 0),
                'salio_a_ruta' => (float) ($porTipo[MovimientoInventario::TIPO_SALIDA_RUTA] ?? 0),
                'volvio_de_ruta' => (float) ($porTipo[MovimientoInventario::TIPO_RETORNO_RUTA] ?? 0),
                'merma' => (float) ($porTipo[MovimientoInventario::TIPO_MERMA] ?? 0),
                'ajustes' => (float) ($porTipo[MovimientoInventario::TIPO_AJUSTE] ?? 0),
                'productos_bajo_minimo' => $bajoMinimo,
                'productos_en_negativo' => $enNegativo,
            ],
        ]);
    }
}
