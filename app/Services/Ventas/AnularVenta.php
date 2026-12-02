<?php

namespace App\Services\Ventas;

use App\Exceptions\ReglaDeNegocio;
use App\Models\AplicacionCobro;
use App\Models\Cliente;
use App\Models\JornadaRuta;
use App\Models\MovimientoCredito;
use App\Models\MovimientoGarrafon;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\Rutas\RecalcularJornada;
use Illuminate\Support\Facades\DB;

/**
 * Anula una venta y deshace todo lo que movió.
 *
 * No se borra nada: la venta queda marcada como anulada y cada reverso
 * deja su propio movimiento. Así el historial sigue explicando por qué el
 * saldo del cliente es el que es.
 */
class AnularVenta
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    public function __invoke(Venta $venta, User $usuario, string $motivo): Venta
    {
        return DB::transaction(function () use ($venta, $usuario, $motivo) {
            $venta->refresh();

            if ($venta->estado === Venta::ESTADO_ANULADA) {
                throw new ReglaDeNegocio('Esta venta ya estaba anulada.');
            }

            $jornada = $venta->jornada_ruta_id
                ? JornadaRuta::find($venta->jornada_ruta_id)
                : null;

            if ($jornada?->estaCerrada()) {
                throw new ReglaDeNegocio(
                    'No se puede anular una venta de una ruta ya cerrada: cambiaría un cuadre que el repartidor ya firmó.',
                );
            }

            $cliente = $venta->cliente_id
                ? Cliente::lockForUpdate()->find($venta->cliente_id)
                : null;

            $this->revertirCredito($venta, $cliente, $usuario);
            $this->revertirGarrafones($venta, $cliente, $usuario);
            $this->revertirInventario($venta);
            $this->reabrirPedido($venta);

            $venta->update([
                'estado' => Venta::ESTADO_ANULADA,
                'motivo_anulacion' => $motivo,
            ]);

            if ($jornada) {
                ($this->recalcularJornada)($jornada);
            }

            return $venta->load('items.producto', 'cliente');
        });
    }

    /**
     * Si al fiado ya le abonaron, anular la venta dejaría el abono sin
     * respaldo. En ese caso hay que registrar una nota de crédito o
     * devolver el dinero, no anular.
     */
    private function revertirCredito(Venta $venta, ?Cliente $cliente, User $usuario): void
    {
        if ((float) $venta->monto_credito <= 0 || ! $cliente) {
            return;
        }

        $cargo = MovimientoCredito::where('venta_id', $venta->id)
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->first();

        if ($cargo && AplicacionCobro::where('movimiento_cargo_id', $cargo->id)->exists()) {
            throw new ReglaDeNegocio(
                'Esta venta al crédito ya tiene abonos aplicados. Registre la devolución en vez de anularla.',
            );
        }

        $monto = (float) $venta->monto_credito;
        $anterior = (float) $cliente->saldo_credito;
        $nuevo = round($anterior - $monto, 2);

        $cliente->update(['saldo_credito' => $nuevo]);

        $cargo?->update(['saldo_pendiente' => 0]);

        MovimientoCredito::create([
            'empresa_id' => $venta->empresa_id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => now(),
            'tipo' => MovimientoCredito::TIPO_AJUSTE,
            'monto' => $monto,
            'saldo_anterior' => $anterior,
            'saldo_nuevo' => $nuevo,
            'venta_id' => $venta->id,
            'concepto' => "Anulación de la venta {$venta->numero}",
            'registrado_por' => $usuario->id,
        ]);
    }

    private function revertirGarrafones(Venta $venta, ?Cliente $cliente, User $usuario): void
    {
        $diferencia = $venta->envasesPrestados();

        if ($diferencia === 0 || ! $cliente) {
            return;
        }

        $anterior = (int) $cliente->garrafones_prestados;
        $nuevo = $anterior - $diferencia;

        $cliente->update(['garrafones_prestados' => $nuevo]);

        MovimientoGarrafon::create([
            'empresa_id' => $venta->empresa_id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => now(),
            'tipo' => MovimientoGarrafon::TIPO_AJUSTE,
            'cantidad' => -$diferencia,
            'saldo_anterior' => $anterior,
            'saldo_nuevo' => $nuevo,
            'venta_id' => $venta->id,
            'jornada_ruta_id' => $venta->jornada_ruta_id,
            'concepto' => "Anulación de la venta {$venta->numero}",
            'registrado_por' => $usuario->id,
        ]);
    }

    /** Solo las ventas de planta tocaron la existencia. */
    private function revertirInventario(Venta $venta): void
    {
        $movimientos = MovimientoInventario::where('venta_id', $venta->id)
            ->where('tipo', MovimientoInventario::TIPO_VENTA_PLANTA)
            ->get();

        foreach ($movimientos as $movimiento) {
            $producto = Producto::lockForUpdate()->find($movimiento->producto_id);

            if (! $producto) {
                continue;
            }

            $cantidad = abs((float) $movimiento->cantidad);
            $anterior = (float) $producto->existencia;
            $nueva = $anterior + $cantidad;

            $producto->update(['existencia' => $nueva]);

            MovimientoInventario::create([
                'empresa_id' => $venta->empresa_id,
                'producto_id' => $producto->id,
                'fecha_hora' => now(),
                'tipo' => MovimientoInventario::TIPO_AJUSTE,
                'cantidad' => $cantidad,
                'existencia_anterior' => $anterior,
                'existencia_nueva' => $nueva,
                'venta_id' => $venta->id,
                'concepto' => "Anulación de la venta {$venta->numero}",
                'registrado_por' => $venta->registrado_por,
            ]);
        }
    }

    private function reabrirPedido(Venta $venta): void
    {
        if (! $venta->pedido_id) {
            return;
        }

        Pedido::where('id', $venta->pedido_id)->update([
            'estado' => Pedido::ESTADO_PENDIENTE,
        ]);
    }
}
