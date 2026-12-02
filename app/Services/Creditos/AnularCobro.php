<?php

namespace App\Services\Creditos;

use App\Exceptions\ReglaDeNegocio;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\JornadaRuta;
use App\Models\MovimientoCredito;
use App\Models\User;
use App\Services\Rutas\RecalcularJornada;
use Illuminate\Support\Facades\DB;

/**
 * Anula un abono: las facturas que había saldado vuelven a quedar
 * pendientes y el saldo del cliente sube de nuevo.
 *
 * Como con las ventas, no se borra nada. El abono queda marcado y el
 * reverso deja su propio movimiento en la cuenta corriente.
 */
class AnularCobro
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    public function __invoke(Cobro $cobro, User $usuario, string $motivo): Cobro
    {
        return DB::transaction(function () use ($cobro, $usuario, $motivo) {
            $cobro->refresh();

            if ($cobro->estado !== 'activo') {
                throw new ReglaDeNegocio('Ese abono ya estaba anulado.');
            }

            $jornada = $cobro->jornada_ruta_id
                ? JornadaRuta::find($cobro->jornada_ruta_id)
                : null;

            if ($jornada?->estaCerrada()) {
                throw new ReglaDeNegocio(
                    'No se puede anular un abono de una ruta ya cerrada: cambiaría un cuadre que el repartidor ya firmó.',
                );
            }

            $cliente = Cliente::lockForUpdate()->findOrFail($cobro->cliente_id);

            $this->devolverLoAplicado($cobro);
            $this->subirElSaldo($cobro, $cliente, $usuario, $motivo);

            $cobro->update([
                'estado' => 'anulado',
                'nota' => trim(($cobro->nota ?? '')."\nAnulado: ".$motivo),
            ]);

            if ($jornada) {
                ($this->recalcularJornada)($jornada);
            }

            return $cobro->load('cliente', 'aplicaciones.cargo');
        });
    }

    /** Cada factura recupera lo que este abono le había descontado. */
    private function devolverLoAplicado(Cobro $cobro): void
    {
        foreach ($cobro->aplicaciones()->get() as $aplicacion) {
            $cargo = MovimientoCredito::lockForUpdate()->find($aplicacion->movimiento_cargo_id);

            $cargo?->update([
                'saldo_pendiente' => round(
                    (float) $cargo->saldo_pendiente + (float) $aplicacion->monto_aplicado,
                    2,
                ),
            ]);

            $aplicacion->delete();
        }
    }

    private function subirElSaldo(Cobro $cobro, Cliente $cliente, User $usuario, string $motivo): void
    {
        $monto = (float) $cobro->monto;
        $anterior = (float) $cliente->saldo_credito;
        $nuevo = round($anterior + $monto, 2);

        $cliente->update(['saldo_credito' => $nuevo]);

        MovimientoCredito::create([
            'empresa_id' => $cobro->empresa_id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => now(),
            'tipo' => MovimientoCredito::TIPO_AJUSTE,
            'monto' => $monto,
            'saldo_anterior' => $anterior,
            'saldo_nuevo' => $nuevo,
            'cobro_id' => $cobro->id,
            'concepto' => "Anulación del abono {$cobro->numero}: {$motivo}",
            'registrado_por' => $usuario->id,
        ]);
    }
}
