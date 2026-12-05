<?php

namespace App\Services\Caja;

use App\Models\AbonoGasto;
use App\Models\Cobro;
use App\Models\CorteCaja;
use App\Models\Gasto;
use App\Models\MovimientoGarrafon;
use App\Models\Venta;
use Illuminate\Support\Facades\DB;

/**
 * Vuelve a calcular cuánto debería haber en la gaveta del mostrador.
 *
 * Se recalcula entero y no sumando poco a poco, por lo mismo que en el
 * cuadre de ruta: una venta anulada o una que se registró tarde dejaría
 * el corte torcido para siempre.
 *
 * Solo entra lo de planta: lo que se vende y se cobra en la ruta lo
 * cuadra el repartidor cuando regresa, y contarlo dos veces haría
 * aparecer un faltante que no existe.
 */
class RecalcularCorteCaja
{
    public function __invoke(CorteCaja $corte): CorteCaja
    {
        return DB::transaction(function () use ($corte) {
            $corte->refresh();

            $dia = $corte->fecha->toDateString();

            $corte->monto_ventas_contado = Venta::activas()
                ->where('canal', Venta::CANAL_PLANTA)
                ->whereNull('jornada_ruta_id')
                ->whereDate('fecha_hora', $dia)
                ->sum('monto_contado');

            $corte->monto_cobros = Cobro::query()
                ->where('estado', 'activo')
                ->whereNull('jornada_ruta_id')
                ->whereDate('fecha_hora', $dia)
                ->sum('monto');

            // El depósito del envase cobrado o devuelto en el mostrador.
            $corte->monto_depositos = MovimientoGarrafon::query()
                ->whereNull('jornada_ruta_id')
                ->whereDate('fecha_hora', $dia)
                ->sum('monto_deposito');

            /*
             * Solo lo que de verdad salió de esta gaveta, y el día en
             * que salió. El recibo de la luz se paga en el banco, y lo
             * que se compró al crédito el día 1 y se abonó el 15 sale de
             * la caja el 15: contarlos aquí inventaría un faltante que
             * nadie se robó.
             *
             * Lo comprado al crédito se cuenta por sus abonos, que es
             * donde quedó anotado cuánto se dio y qué día.
             */
            $deContado = (float) Gasto::query()
                ->whereNull('jornada_ruta_id')
                ->where('al_credito', false)
                ->where('pagado_de_caja', true)
                ->whereDate(DB::raw('coalesce(fecha_pago, fecha)'), $dia)
                ->sum('monto');

            $abonados = (float) AbonoGasto::query()
                ->where('pagado_de_caja', true)
                ->whereDate('fecha', $dia)
                ->whereHas('gasto', fn ($q) => $q->whereNull('jornada_ruta_id'))
                ->sum('monto');

            $corte->monto_gastos = round($deContado + $abonados, 2);

            $corte->monto_debe_haber = round(
                (float) $corte->fondo_inicial
                + (float) $corte->monto_ventas_contado
                + (float) $corte->monto_cobros
                + (float) $corte->monto_depositos
                - (float) $corte->monto_gastos,
                2,
            );

            $corte->monto_contado = round((float) $corte->conteo()->sum('subtotal'), 2);
            $corte->faltante = round((float) $corte->monto_debe_haber - (float) $corte->monto_contado, 2);

            $corte->save();

            return $corte;
        });
    }
}
