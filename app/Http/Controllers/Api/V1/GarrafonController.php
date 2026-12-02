<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\RegistrarMovimientoGarrafonRequest;
use App\Http\Resources\V1\ClienteResource;
use App\Http\Resources\V1\MovimientoGarrafonResource;
use App\Models\Cliente;
use App\Models\MovimientoGarrafon;
use App\Services\Garrafones\RegistrarMovimientoGarrafon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Los envases retornables en poder de los clientes.
 *
 * Es la pérdida que una purificadora no ve venir: no duele de golpe, se
 * escurre garrafón por garrafón.
 */
class GarrafonController extends Controller
{
    private const DIAS_PARA_RECLAMAR = 30;

    public function resumen(): JsonResponse
    {
        $prestados = (int) Cliente::where('garrafones_prestados', '>', 0)->sum('garrafones_prestados');
        $clientes = Cliente::where('garrafones_prestados', '>', 0)->count();

        $idsConMovimientoReciente = MovimientoGarrafon::query()
            ->where('fecha_hora', '>=', today()->subDays(self::DIAS_PARA_RECLAMAR))
            ->distinct()
            ->pluck('cliente_id');

        $quietos = Cliente::where('garrafones_prestados', '>', 0)
            ->whereNotIn('id', $idsConMovimientoReciente);

        return response()->json([
            'data' => [
                'prestados' => $prestados,
                'clientes_con_garrafones' => $clientes,
                'sin_movimiento_hace_mucho' => (int) $quietos->clone()->sum('garrafones_prestados'),
                'clientes_sin_movimiento' => $quietos->clone()->count(),
                'dias_para_reclamar' => self::DIAS_PARA_RECLAMAR,
            ],
        ]);
    }

    /**
     * Quién tiene garrafones, empezando por quien lleva más tiempo sin
     * devolver ninguno: esos son los que hay que ir a buscar.
     */
    public function prestados(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'ruta_id' => ['nullable', 'integer'],
            'dias_minimos' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        // La fecha del último movimiento de cada cliente, para saber desde
        // cuándo no devuelve nada.
        $ultimos = MovimientoGarrafon::query()
            ->selectRaw('cliente_id, MAX(fecha_hora) as ultimo')
            ->groupBy('cliente_id');

        $clientes = Cliente::query()
            ->with('ruta')
            ->where('garrafones_prestados', '>', 0)
            ->leftJoinSub($ultimos, 'ultimos', 'ultimos.cliente_id', '=', 'clientes.id')
            ->when(
                filled($validado['buscar'] ?? null),
                fn ($q) => $q->whereRaw('unaccent(clientes.nombre) ilike unaccent(?)', ['%'.$validado['buscar'].'%']),
            )
            ->when($validado['ruta_id'] ?? null, fn ($q, $id) => $q->where('clientes.ruta_id', $id))
            ->when(
                $validado['dias_minimos'] ?? null,
                fn ($q, $dias) => $q->where(fn ($sub) => $sub
                    ->whereNull('ultimos.ultimo')
                    ->orWhere('ultimos.ultimo', '<', today()->subDays((int) $dias))),
            )
            ->select('clientes.*')
            ->selectRaw('ultimos.ultimo as ultimo_movimiento')
            // Primero los que llevan más tiempo quietos; los que nunca han
            // tenido movimiento van arriba del todo.
            ->orderByRaw('ultimos.ultimo asc nulls first')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        $clientes->getCollection()->transform(function (Cliente $cliente) {
            // Se compara solo la fecha: con la hora, un movimiento de hace
            // 90 días se contaba como 89.
            $cliente->dias_sin_movimiento = $cliente->ultimo_movimiento
                ? (int) today()->diffInDays(
                    Carbon::parse($cliente->ultimo_movimiento)->startOfDay(),
                    absolute: true,
                )
                : null;

            return $cliente;
        });

        return ClienteResource::collection($clientes);
    }

    /** El historial de envases de un cliente. */
    public function movimientos(Request $request, Cliente $cliente): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $movimientos = $cliente->movimientosGarrafon()
            ->orderByDesc('fecha_hora')
            ->orderByDesc('id')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return MovimientoGarrafonResource::collection($movimientos);
    }

    public function store(
        RegistrarMovimientoGarrafonRequest $request,
        RegistrarMovimientoGarrafon $registrar,
    ): JsonResponse {
        $movimiento = $registrar($request->validated(), $request->user());

        return (new MovimientoGarrafonResource($movimiento))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /** Lo que se mueve en total: cuántos salieron y cuántos volvieron. */
    public function flujo(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        $desde = $validado['desde'] ?? today()->startOfMonth()->toDateString();
        $hasta = $validado['hasta'] ?? today()->toDateString();

        $porTipo = MovimientoGarrafon::query()
            ->whereDate('fecha_hora', '>=', $desde)
            ->whereDate('fecha_hora', '<=', $hasta)
            ->selectRaw('tipo, SUM(ABS(cantidad)) as total')
            ->groupBy('tipo')
            ->pluck('total', 'tipo');

        return response()->json([
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'data' => [
                'prestados' => (int) ($porTipo['prestamo'] ?? 0),
                'devueltos' => (int) ($porTipo['devolucion'] ?? 0),
                'perdidos' => (int) ($porTipo['perdida'] ?? 0),
                'ajustes' => (int) ($porTipo['ajuste'] ?? 0),
                'cobrado_por_perdidos' => round((float) DB::table('movimientos_garrafon')
                    ->whereBetween(DB::raw('DATE(fecha_hora)'), [$desde, $hasta])
                    ->where('empresa_id', $request->user()->empresa_id)
                    ->sum('monto_cobrado'), 2),
            ],
        ]);
    }
}
