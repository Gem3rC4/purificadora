<?php

namespace App\Http\Resources\V1;

use App\Models\Pedido;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Pedido */
class PedidoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'numero' => $this->numero,
            'estado' => $this->estado,
            'origen' => $this->origen,
            'forma_pago_prevista' => $this->forma_pago_prevista,
            'fecha_pedido' => $this->fecha_pedido,
            'fecha_entrega' => $this->fecha_entrega,
            'total_estimado' => $this->total_estimado,
            'direccion_entrega' => $this->direccion_entrega,
            'notas' => $this->notas,

            'cliente' => $this->whenLoaded('cliente', fn () => [
                'id' => $this->cliente->id,
                'nombre' => $this->cliente->nombre,
                'telefono' => $this->cliente->telefono,
                'direccion' => $this->cliente->direccion,
                'referencia' => $this->cliente->referencia,
                'garrafones_prestados' => $this->cliente->garrafones_prestados,
            ]),

            'ruta' => $this->whenLoaded('ruta', fn () => $this->ruta ? [
                'id' => $this->ruta->id,
                'nombre' => $this->ruta->nombre,
            ] : null),

            'jornada_ruta_id' => $this->jornada_ruta_id,

            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'producto_id' => $item->producto_id,
                'producto' => $item->relationLoaded('producto') ? $item->producto->nombre : null,
                'cantidad' => $item->cantidad,
                'precio_unitario' => $item->precio_unitario,
                'importe' => $item->importe,
            ])),

            'creado_en' => $this->created_at,
        ];
    }
}
