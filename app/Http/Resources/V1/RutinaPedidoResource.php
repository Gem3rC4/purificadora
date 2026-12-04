<?php

namespace App\Http\Resources\V1;

use App\Models\RutinaPedido;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin RutinaPedido */
class RutinaPedidoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cliente_id' => $this->cliente_id,
            'cliente' => $this->whenLoaded('cliente', fn () => $this->cliente ? [
                'id' => $this->cliente->id,
                'nombre' => $this->cliente->nombre,
                'direccion' => $this->cliente->direccion,
                'ruta' => $this->cliente->relationLoaded('ruta') ? $this->cliente->ruta?->nombre : null,
            ] : null),
            'dias' => array_map('intval', $this->dias ?? []),
            'forma_pago_prevista' => $this->forma_pago_prevista,
            'notas' => $this->notas,
            'activo' => $this->activo,
            'generado_hasta' => $this->generado_hasta,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'producto_id' => $item->producto_id,
                'producto' => $item->relationLoaded('producto') ? $item->producto?->nombre : null,
                'cantidad' => $item->cantidad,
            ])->values()),
        ];
    }
}
