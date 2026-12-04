<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\GastoResource;
use App\Models\Gasto;
use App\Services\Caja\ExigirCajaAbierta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Lo que la purificadora debe.
 *
 * Un gasto al crédito es una cuenta por pagar hasta que alguien diga
 * que se pagó. Mientras tanto aparece aquí, y si ya se le pasó el
 * plazo, aparece de primero.
 */
class CuentaPorPagarController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'proveedor_id' => ['nullable', 'integer'],
            'solo_vencidas' => ['nullable', 'boolean'],
            'incluir_pagadas' => ['nullable', 'boolean'],
        ]);

        $cuentas = Gasto::query()
            ->with(['proveedor', 'categoria'])
            ->where('al_credito', true)
            ->when(! ($validado['incluir_pagadas'] ?? false), fn ($q) => $q->whereNull('fecha_pago'))
            ->when($validado['proveedor_id'] ?? null, fn ($q, $id) => $q->where('proveedor_id', $id))
            ->when(
                $validado['solo_vencidas'] ?? false,
                fn ($q) => $q->whereNull('fecha_pago')->whereDate('fecha_vencimiento', '<', today()),
            )
            // Lo que vence antes va primero; lo que no tiene plazo, al final.
            ->orderByRaw('fecha_vencimiento asc nulls last')
            ->orderBy('fecha')
            ->get();

        $pendientes = $cuentas->whereNull('fecha_pago');

        return response()->json([
            'totales' => [
                'por_pagar' => round((float) $pendientes->sum('monto'), 2),
                'vencido' => round((float) $pendientes
                    ->filter(fn (Gasto $gasto) => $gasto->estaVencido())
                    ->sum('monto'), 2),
                'cuentas' => $pendientes->count(),
                'proveedores' => $pendientes->pluck('proveedor_id')->filter()->unique()->count(),
            ],
            'por_proveedor' => $pendientes
                ->groupBy('proveedor_id')
                ->map(fn ($suyas, $proveedorId) => [
                    'proveedor_id' => $proveedorId === '' ? null : (int) $proveedorId,
                    'proveedor' => $suyas->first()->proveedor?->nombre ?? 'Sin proveedor',
                    'cuentas' => $suyas->count(),
                    'total' => round((float) $suyas->sum('monto'), 2),
                    'vencido' => round((float) $suyas
                        ->filter(fn (Gasto $gasto) => $gasto->estaVencido())
                        ->sum('monto'), 2),
                ])
                ->sortByDesc('total')
                ->values(),
            'data' => GastoResource::collection($cuentas)->resolve($request),
        ]);
    }

    /** Saldar una cuenta: decir cuándo se pagó y de dónde salió. */
    public function pagar(Request $request, Gasto $gasto): GastoResource
    {
        if (! $gasto->al_credito) {
            throw new ReglaDeNegocio('Ese gasto no quedó debiendo: ya estaba pagado.', 'gasto');
        }

        if ($gasto->fecha_pago) {
            throw new ReglaDeNegocio(
                'Esa cuenta ya se pagó el '.$gasto->fecha_pago->format('d/m/Y').'.',
                'gasto',
            );
        }

        $validado = $request->validate([
            'fecha_pago' => ['nullable', 'date', 'before_or_equal:today'],
            'forma_pago' => ['required', Rule::in(['efectivo', 'transferencia'])],
            // Si el dinero salió de la gaveta del mostrador, entra en el
            // corte de ese día, no en el del día de la compra.
            'pagado_de_caja' => ['boolean'],
        ], [
            'fecha_pago.before_or_equal' => 'No se puede pagar con fecha futura.',
        ]);

        $fecha = isset($validado['fecha_pago'])
            ? Carbon::parse($validado['fecha_pago'])
            : today();

        $deLaCaja = (bool) ($validado['pagado_de_caja'] ?? false);

        if ($deLaCaja) {
            app(ExigirCajaAbierta::class)($fecha->toDateString(), 'fecha_pago');
        }

        $gasto->update([
            'fecha_pago' => $fecha,
            'forma_pago' => $validado['forma_pago'],
            'pagado_de_caja' => $deLaCaja,
        ]);

        return new GastoResource($gasto->load('proveedor', 'categoria'));
    }
}
