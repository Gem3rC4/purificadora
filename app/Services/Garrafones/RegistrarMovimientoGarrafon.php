<?php

namespace App\Services\Garrafones;

use App\Exceptions\ReglaDeNegocio;
use App\Models\Cliente;
use App\Models\MovimientoCredito;
use App\Models\MovimientoGarrafon;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Movimientos de envases que no vienen de una venta: el cliente devuelve
 * vacíos sin comprar, se da por perdido un garrafón, o se corrige un
 * conteo que estaba mal.
 *
 * Los de una venta los registra RegistrarVenta; aquí van los sueltos.
 */
class RegistrarMovimientoGarrafon
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function __invoke(array $datos, User $usuario): MovimientoGarrafon
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $cliente = Cliente::lockForUpdate()->find($datos['cliente_id']);

            if (! $cliente) {
                throw new ReglaDeNegocio('El cliente no existe en esta purificadora.', 'cliente_id');
            }

            $tipo = $datos['tipo'];
            $cantidad = $this->cantidadConSigno($tipo, (int) $datos['cantidad']);

            $anterior = (int) $cliente->garrafones_prestados;
            $nuevo = $anterior + $cantidad;

            $this->exigirQueCuadre($tipo, $cliente, $anterior, $nuevo);

            $cliente->update(['garrafones_prestados' => $nuevo]);

            $movimiento = MovimientoGarrafon::create([
                'empresa_id' => $usuario->empresa_id,
                'cliente_id' => $cliente->id,
                'fecha_hora' => now(),
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'saldo_anterior' => $anterior,
                'saldo_nuevo' => $nuevo,
                'monto_cobrado' => 0,
                'concepto' => $datos['concepto'] ?? $this->conceptoPorDefecto($tipo),
                'registrado_por' => $usuario->id,
            ]);

            if ($tipo === MovimientoGarrafon::TIPO_PERDIDA && ! empty($datos['cobrar_al_cliente'])) {
                $this->cobrarElEnvase($movimiento, $cliente, (float) ($datos['precio_envase'] ?? 0), $usuario);
            }

            return $movimiento->load('cliente');
        });
    }

    /** Prestar suma; devolver y dar por perdido restan. */
    private function cantidadConSigno(string $tipo, int $cantidad): int
    {
        return match ($tipo) {
            MovimientoGarrafon::TIPO_PRESTAMO => $cantidad,
            MovimientoGarrafon::TIPO_DEVOLUCION,
            MovimientoGarrafon::TIPO_PERDIDA => -$cantidad,
            // El ajuste lleva el signo que le pongan: corrige para los dos lados.
            MovimientoGarrafon::TIPO_AJUSTE => $cantidad,
            default => throw new ReglaDeNegocio('Ese tipo de movimiento no existe.', 'tipo'),
        };
    }

    /**
     * Nadie puede devolver más garrafones de los que tiene. Si el conteo
     * estaba mal, lo que corresponde es un ajuste, que deja constancia de
     * que se corrigió a mano.
     */
    private function exigirQueCuadre(string $tipo, Cliente $cliente, int $anterior, int $nuevo): void
    {
        if ($tipo === MovimientoGarrafon::TIPO_AJUSTE) {
            if ($nuevo < 0) {
                throw new ReglaDeNegocio(
                    'El ajuste dejaría a «'.$cliente->nombre.'» con garrafones en negativo.',
                    'cantidad',
                );
            }

            return;
        }

        if ($nuevo < 0) {
            throw new ReglaDeNegocio(sprintf(
                '«%s» tiene %d garrafones prestados, no se pueden descontar más. Si el conteo estaba mal, use un ajuste.',
                $cliente->nombre,
                $anterior,
            ), 'cantidad');
        }
    }

    private function conceptoPorDefecto(string $tipo): string
    {
        return match ($tipo) {
            MovimientoGarrafon::TIPO_DEVOLUCION => 'Devolución de vacíos',
            MovimientoGarrafon::TIPO_PRESTAMO => 'Garrafones prestados',
            MovimientoGarrafon::TIPO_PERDIDA => 'Garrafones dados por perdidos',
            default => 'Ajuste de conteo',
        };
    }

    /**
     * Cobrar un envase perdido es una deuda por daños, no una venta al
     * crédito: no pasa por el límite ni pide que tenga crédito
     * autorizado, porque el garrafón ya no está.
     */
    private function cobrarElEnvase(
        MovimientoGarrafon $movimiento,
        Cliente $cliente,
        float $precioEnvase,
        User $usuario,
    ): void {
        if ($precioEnvase <= 0) {
            throw new ReglaDeNegocio(
                'Indique a cuánto se le cobra cada garrafón perdido.',
                'precio_envase',
            );
        }

        $monto = round($precioEnvase * abs($movimiento->cantidad), 2);
        $anterior = (float) $cliente->saldo_credito;
        $nuevo = round($anterior + $monto, 2);

        $cliente->update(['saldo_credito' => $nuevo]);
        $movimiento->update(['monto_cobrado' => $monto]);

        MovimientoCredito::create([
            'empresa_id' => $movimiento->empresa_id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => $movimiento->fecha_hora,
            'tipo' => MovimientoCredito::TIPO_CARGO,
            'monto' => $monto,
            'saldo_anterior' => $anterior,
            'saldo_nuevo' => $nuevo,
            'saldo_pendiente' => $monto,
            'fecha_vencimiento' => $movimiento->fecha_hora->copy()->addDays((int) $cliente->dias_credito),
            'concepto' => abs($movimiento->cantidad).' garrafón(es) no devuelto(s)',
            'registrado_por' => $usuario->id,
        ]);
    }
}
