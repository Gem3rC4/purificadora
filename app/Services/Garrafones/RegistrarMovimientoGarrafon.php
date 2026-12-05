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
 *
 * Aquí se mueve también el dinero del envase: el depósito que el cliente
 * deja en garantía. Ese dinero es de él y está en la caja de uno, así
 * que se lleva su cuenta cliente por cliente para saber cuánto habría
 * que devolver si mañana todos entregaran sus garrafones.
 */
class RegistrarMovimientoGarrafon
{
    /**
     * @param  array<string, mixed>  $datos
     */
    public function __invoke(array $datos, User $usuario): MovimientoGarrafon
    {
        /*
         * El celular le pone un número a cada cosa antes de mandarla,
         * así que la misma devolución nunca entra dos veces aunque la
         * cola la reintente.
         */
        if (! empty($datos['uuid'])) {
            $existente = MovimientoGarrafon::where('uuid', $datos['uuid'])->first();

            if ($existente) {
                return $existente->load('cliente');
            }
        }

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

            $deposito = $this->depositoDelMovimiento($tipo, $datos, $cliente, abs($cantidad), $usuario);

            $cliente->update([
                'garrafones_prestados' => $nuevo,
                'deposito_en_garantia' => round((float) $cliente->deposito_en_garantia + $deposito, 2),
            ]);

            $movimiento = MovimientoGarrafon::create([
                'uuid' => $datos['uuid'] ?? null,
                'empresa_id' => $usuario->empresa_id,
                'cliente_id' => $cliente->id,
                'fecha_hora' => now(),
                'tipo' => $tipo,
                'cantidad' => $cantidad,
                'saldo_anterior' => $anterior,
                'saldo_nuevo' => $nuevo,
                'monto_cobrado' => 0,
                'monto_deposito' => $deposito,
                'jornada_ruta_id' => $datos['jornada_ruta_id'] ?? null,
                'concepto' => $datos['concepto'] ?? $this->conceptoPorDefecto($tipo),
                'registrado_por' => $usuario->id,
            ]);

            if ($tipo === MovimientoGarrafon::TIPO_PERDIDA && ! empty($datos['cobrar_al_cliente'])) {
                // Lo que ya había dejado en garantía se le abona: el
                // depósito existe justamente para cubrir este caso.
                $this->cobrarElEnvase(
                    $movimiento,
                    $cliente,
                    (float) ($datos['precio_envase'] ?? 0),
                    $usuario,
                    abs($deposito),
                );
            }

            return $movimiento->load('cliente');
        });
    }

    /**
     * El dinero del envase que entra o sale con este movimiento.
     *
     * Devuelve positivo cuando el cliente deja depósito y negativo
     * cuando se le devuelve o se le aplica a un garrafón perdido.
     *
     * @param  array<string, mixed>  $datos
     */
    private function depositoDelMovimiento(
        string $tipo,
        array $datos,
        Cliente $cliente,
        int $cantidad,
        User $usuario,
    ): float {
        $enGarantia = round((float) $cliente->deposito_en_garantia, 2);

        if ($tipo === MovimientoGarrafon::TIPO_PRESTAMO && ! empty($datos['cobrar_deposito'])) {
            $monto = $this->montoDelDeposito($datos, $cantidad, $usuario);

            if ($monto <= 0) {
                throw new ReglaDeNegocio(
                    'Indique cuánto deja de depósito por cada garrafón, o póngalo en los datos de la purificadora.',
                    'monto_deposito',
                );
            }

            return $monto;
        }

        if ($tipo === MovimientoGarrafon::TIPO_DEVOLUCION && ! empty($datos['devolver_deposito'])) {
            $monto = $this->montoDelDeposito($datos, $cantidad, $usuario);

            if ($monto <= 0) {
                throw new ReglaDeNegocio(
                    'Indique cuánto se le devuelve de depósito.',
                    'monto_deposito',
                );
            }

            // No se puede devolver más de lo que dejó: sería regalarle
            // dinero de la caja por un garrafón que nunca pagó.
            if ($monto > $enGarantia + 0.001) {
                throw new ReglaDeNegocio(sprintf(
                    '«%s» tiene Q %s en garantía: no se le pueden devolver Q %s.',
                    $cliente->nombre,
                    number_format($enGarantia, 2),
                    number_format($monto, 2),
                ), 'monto_deposito');
            }

            return -$monto;
        }

        // Un garrafón que se da por perdido se cubre con lo que el
        // cliente dejó en garantía, hasta donde alcance.
        if ($tipo === MovimientoGarrafon::TIPO_PERDIDA && ! empty($datos['usar_deposito'])) {
            $monto = min($this->montoDelDeposito($datos, $cantidad, $usuario), $enGarantia);

            return $monto > 0 ? -round($monto, 2) : 0.0;
        }

        return 0.0;
    }

    /**
     * Lo que se dice en la pantalla, y si no se dijo, la tarifa que la
     * purificadora tenga guardada.
     *
     * @param  array<string, mixed>  $datos
     */
    private function montoDelDeposito(array $datos, int $cantidad, User $usuario): float
    {
        if (filled($datos['monto_deposito'] ?? null)) {
            return round((float) $datos['monto_deposito'], 2);
        }

        $tarifa = (float) ($usuario->empresa?->config('deposito_por_garrafon') ?? 0);

        return round($tarifa * $cantidad, 2);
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
        float $depositoAplicado = 0,
    ): void {
        if ($precioEnvase <= 0) {
            throw new ReglaDeNegocio(
                'Indique a cuánto se le cobra cada garrafón perdido.',
                'precio_envase',
            );
        }

        $monto = round($precioEnvase * abs($movimiento->cantidad) - $depositoAplicado, 2);

        // Si el depósito cubría el envase entero, no queda nada que cobrar.
        if ($monto <= 0) {
            return;
        }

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
