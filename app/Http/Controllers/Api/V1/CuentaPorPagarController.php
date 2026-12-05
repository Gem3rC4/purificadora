<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\GastoResource;
use App\Models\AbonoGasto;
use App\Models\Gasto;
use App\Services\Caja\ExigirCajaAbierta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lo que la purificadora debe.
 *
 * Un gasto al crédito es una cuenta por pagar hasta que termina de
 * saldarse. Mientras tanto aparece aquí, y si ya se le pasó el plazo,
 * aparece de primero.
 *
 * Casi nunca se paga de un solo: se abona lo que hay y el resto queda
 * debiendo, así que lo que cuenta no es el monto de la compra sino lo
 * que todavía se debe de ella.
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
            ->with(['proveedor', 'categoria', 'abonos'])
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
                'por_pagar' => round($pendientes->sum(fn (Gasto $gasto) => $gasto->saldo()), 2),
                'vencido' => round($pendientes
                    ->filter(fn (Gasto $gasto) => $gasto->estaVencido())
                    ->sum(fn (Gasto $gasto) => $gasto->saldo()), 2),
                'cuentas' => $pendientes->count(),
                'proveedores' => $pendientes->pluck('proveedor_id')->filter()->unique()->count(),
            ],
            'por_proveedor' => $pendientes
                ->groupBy('proveedor_id')
                ->map(fn ($suyas, $proveedorId) => [
                    'proveedor_id' => $proveedorId === '' ? null : (int) $proveedorId,
                    'proveedor' => $suyas->first()->proveedor?->nombre ?? 'Sin proveedor',
                    'cuentas' => $suyas->count(),
                    'total' => round($suyas->sum(fn (Gasto $gasto) => $gasto->saldo()), 2),
                    'vencido' => round($suyas
                        ->filter(fn (Gasto $gasto) => $gasto->estaVencido())
                        ->sum(fn (Gasto $gasto) => $gasto->saldo()), 2),
                ])
                ->sortByDesc('total')
                ->values(),
            'data' => GastoResource::collection($cuentas)->resolve($request),
        ]);
    }

    /**
     * Abonar a una cuenta: cuánto se le dio, cuándo y de dónde salió.
     *
     * Sin monto se entiende que se saldó completa, que es lo que se
     * hacía antes de que hubiera abonos.
     */
    public function pagar(Request $request, Gasto $gasto): GastoResource
    {
        if (! $gasto->al_credito) {
            throw new ReglaDeNegocio('Ese gasto no quedó debiendo: ya estaba pagado.', 'gasto');
        }

        if ($gasto->fecha_pago) {
            throw new ReglaDeNegocio(
                'Esa cuenta ya se terminó de pagar el '.$gasto->fecha_pago->format('d/m/Y').'.',
                'gasto',
            );
        }

        $validado = $request->validate([
            'fecha_pago' => ['nullable', 'date', 'before_or_equal:today'],
            'monto' => ['nullable', 'numeric', 'min:0.01'],
            'forma_pago' => ['required', Rule::in(['efectivo', 'transferencia'])],
            // Si el dinero salió de la gaveta del mostrador, entra en el
            // corte de ese día, no en el del día de la compra.
            'pagado_de_caja' => ['boolean'],
            'nota' => ['nullable', 'string', 'max:255'],
        ], [
            'fecha_pago.before_or_equal' => 'No se puede pagar con fecha futura.',
        ]);

        $saldo = $gasto->saldo();
        $monto = round((float) ($validado['monto'] ?? $saldo), 2);

        if ($monto > $saldo + 0.001) {
            throw new ReglaDeNegocio(sprintf(
                'De esa cuenta solo se deben Q %s: no se le pueden abonar Q %s.',
                number_format($saldo, 2),
                number_format($monto, 2),
            ), 'monto');
        }

        $fecha = isset($validado['fecha_pago'])
            ? Carbon::parse($validado['fecha_pago'])
            : today();

        $deLaCaja = (bool) ($validado['pagado_de_caja'] ?? false);

        if ($deLaCaja) {
            app(ExigirCajaAbierta::class)($fecha->toDateString(), 'fecha_pago');
        }

        DB::transaction(function () use ($gasto, $monto, $fecha, $deLaCaja, $validado, $request) {
            AbonoGasto::create([
                'empresa_id' => $gasto->empresa_id,
                'gasto_id' => $gasto->id,
                'fecha' => $fecha,
                'monto' => $monto,
                'forma_pago' => $validado['forma_pago'],
                'pagado_de_caja' => $deLaCaja,
                'nota' => $validado['nota'] ?? null,
                'registrado_por' => $request->user()->id,
            ]);

            // La cuenta se cierra el día del abono que la termina de
            // saldar: esa es la fecha que lleva «fecha_pago».
            if ($gasto->fresh()->saldo() <= 0.001) {
                $gasto->update(['fecha_pago' => $fecha]);
            }
        });

        return new GastoResource($gasto->fresh()->load('proveedor', 'categoria', 'abonos'));
    }
}
