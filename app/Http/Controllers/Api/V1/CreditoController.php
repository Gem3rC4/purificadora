<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ClienteResource;
use App\Http\Resources\V1\MovimientoCreditoResource;
use App\Models\Cliente;
use App\Models\MovimientoCredito;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * La cartera: quién debe, desde cuándo y cuánto está vencido.
 */
class CreditoController extends Controller
{
    /**
     * Resumen para la pantalla de inicio: los créditos por cobrar y la
     * alerta de vencidos.
     */
    public function resumen(): JsonResponse
    {
        $porCobrar = (float) Cliente::where('saldo_credito', '>', 0)->sum('saldo_credito');

        $vencidos = MovimientoCredito::query()
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->where('saldo_pendiente', '>', 0)
            ->whereDate('fecha_vencimiento', '<', today());

        $montoVencido = (float) $vencidos->clone()->sum('saldo_pendiente');
        $clientesVencidos = $vencidos->clone()->distinct()->count('cliente_id');

        $garrafonesPrestados = (int) Cliente::sum('garrafones_prestados');

        return response()->json([
            'data' => [
                'por_cobrar' => round($porCobrar, 2),
                'vencido' => round($montoVencido, 2),
                'por_vencer' => round($porCobrar - $montoVencido, 2),
                'clientes_con_saldo' => Cliente::where('saldo_credito', '>', 0)->count(),
                'clientes_vencidos' => $clientesVencidos,
                'garrafones_prestados' => $garrafonesPrestados,
            ],
        ]);
    }

    /** Lista de morosos, del más atrasado al menos. */
    public function vencidos(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'dias_minimos' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $corte = today()->subDays($validado['dias_minimos'] ?? 0);

        $idsMorosos = MovimientoCredito::query()
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->where('saldo_pendiente', '>', 0)
            ->whereDate('fecha_vencimiento', '<', $corte)
            ->pluck('cliente_id')
            ->unique();

        $clientes = Cliente::query()
            ->with(['ruta', 'cargosVencidos'])
            ->whereIn('id', $idsMorosos)
            ->orderByDesc('saldo_credito')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return ClienteResource::collection($clientes);
    }

    /**
     * Estado de cuenta de un cliente: su historial de cargos y abonos, más
     * el resumen que se le enseña cuando reclama.
     */
    public function estadoCuenta(Request $request, Cliente $cliente): JsonResponse
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $movimientos = $cliente->movimientosCredito()
            ->when($validado['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha_hora', '>=', $d))
            ->when($validado['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha_hora', '<=', $h))
            ->orderByDesc('fecha_hora')
            ->orderByDesc('id')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        $vencido = (float) $cliente->cargosVencidos()->sum('saldo_pendiente');
        $saldo = (float) $cliente->saldo_credito;

        return response()->json([
            'cliente' => [
                'id' => $cliente->id,
                'nombre' => $cliente->nombre,
                'telefono' => $cliente->telefono,
                'direccion' => $cliente->direccion,
            ],
            'resumen' => [
                'saldo' => round(max($saldo, 0), 2),
                // Si abonó de más, el excedente le queda a favor.
                'a_favor' => round(max(-$saldo, 0), 2),
                'vencido' => round($vencido, 2),
                'por_vencer' => round(max($saldo, 0) - $vencido, 2),
                'limite_credito' => $cliente->limite_credito,
                'disponible' => round(
                    max(0, (float) $cliente->limite_credito - max($saldo, 0)),
                    2,
                ),
                'garrafones_prestados' => $cliente->garrafones_prestados,
            ],
            'movimientos' => MovimientoCreditoResource::collection($movimientos),
            'meta' => [
                'total' => $movimientos->total(),
                'pagina_actual' => $movimientos->currentPage(),
                'ultima_pagina' => $movimientos->lastPage(),
            ],
        ]);
    }
}
