<?php

namespace App\Services\Pedidos;

use App\Models\Cliente;
use App\Models\Correlativo;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\RutinaPedido;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Arma los pedidos del día a partir de las rutinas.
 *
 * Corre temprano, antes de cargar los camiones, para que el pedido ya
 * esté en la lista cuando en la planta decidan qué sube a cada ruta.
 *
 * Dos cosas importan aquí: que correr dos veces el mismo día no
 * duplique nada —de ahí `generado_hasta`— y que un pedido ya anotado a
 * mano para ese cliente y ese día no se repita.
 */
class GenerarPedidosDeRutina
{
    /**
     * @return int cuántos pedidos se armaron
     */
    public function __invoke(?Carbon $fecha = null): int
    {
        $dia = ($fecha ?? today())->copy()->startOfDay();
        $armados = 0;

        $rutinas = RutinaPedido::query()
            ->where('activo', true)
            ->with(['items.producto', 'cliente'])
            ->get();

        foreach ($rutinas as $rutina) {
            if (! $rutina->leTocaEl($dia) || ! $rutina->items->count()) {
                continue;
            }

            // Ya se armó para este día (o para uno posterior, si alguien
            // adelantó la corrida): no se vuelve a hacer.
            if ($rutina->generado_hasta && $rutina->generado_hasta->greaterThanOrEqualTo($dia)) {
                continue;
            }

            if (! $rutina->cliente || ! $rutina->cliente->activo) {
                continue;
            }

            if ($this->yaHayPedido($rutina, $dia)) {
                $rutina->update(['generado_hasta' => $dia]);

                continue;
            }

            $this->armar($rutina, $dia);
            $armados++;
        }

        return $armados;
    }

    /** Alguien ya lo anotó a mano: la rutina no tiene que insistir. */
    private function yaHayPedido(RutinaPedido $rutina, Carbon $dia): bool
    {
        return Pedido::where('cliente_id', $rutina->cliente_id)
            ->whereDate('fecha_entrega', $dia)
            ->whereIn('estado', [Pedido::ESTADO_PENDIENTE, Pedido::ESTADO_ASIGNADO])
            ->exists();
    }

    private function armar(RutinaPedido $rutina, Carbon $dia): void
    {
        DB::transaction(function () use ($rutina, $dia) {
            /** @var Cliente $cliente */
            $cliente = $rutina->cliente;

            $pedido = Pedido::create([
                'empresa_id' => $rutina->empresa_id,
                'numero' => Correlativo::siguiente($rutina->empresa_id, Correlativo::PEDIDO),
                'cliente_id' => $cliente->id,
                'rutina_pedido_id' => $rutina->id,
                'fecha_pedido' => now(),
                'fecha_entrega' => $dia,
                'origen' => 'rutina',
                // Se deja en la ruta del cliente: es a donde iría de
                // todas formas, y en la planta pueden cambiarla.
                'ruta_id' => $cliente->ruta_id,
                'estado' => $cliente->ruta_id ? Pedido::ESTADO_ASIGNADO : Pedido::ESTADO_PENDIENTE,
                'forma_pago_prevista' => $rutina->forma_pago_prevista,
                'direccion_entrega' => $cliente->direccion,
                'notas' => $rutina->notas,
            ]);

            $total = 0.0;

            foreach ($rutina->items as $item) {
                /** @var Producto|null $producto */
                $producto = $item->producto;

                if (! $producto || ! $producto->vendible) {
                    continue;
                }

                $precio = (float) $producto->precioPara($cliente);
                $importe = round($precio * $item->cantidad, 2);
                $total += $importe;

                $pedido->items()->create([
                    'producto_id' => $producto->id,
                    'cantidad' => $item->cantidad,
                    'precio_unitario' => $precio,
                    'importe' => $importe,
                ]);
            }

            $pedido->update(['total_estimado' => round($total, 2)]);
            $rutina->update(['generado_hasta' => $dia]);
        });
    }
}
