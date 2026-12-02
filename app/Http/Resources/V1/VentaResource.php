<?php

namespace App\Http\Resources\V1;

use App\Models\Venta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Venta */
class VentaResource extends JsonResource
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
            'fecha_hora' => $this->fecha_hora,
            'canal' => $this->canal,
            'forma_pago' => $this->forma_pago,
            'estado' => $this->estado,

            'subtotal' => $this->subtotal,
            'descuento' => $this->descuento,
            'total' => $this->total,
            'monto_contado' => $this->monto_contado,
            'monto_credito' => $this->monto_credito,

            'envases_entregados' => $this->envases_entregados,
            'envases_recibidos' => $this->envases_recibidos,
            'envases_prestados' => $this->envasesPrestados(),

            'cliente' => $this->whenLoaded('cliente', fn () => $this->cliente ? [
                'id' => $this->cliente->id,
                'nombre' => $this->cliente->nombre,
                'saldo_credito' => $this->cliente->saldo_credito,
                'garrafones_prestados' => $this->cliente->garrafones_prestados,
            ] : null),

            'jornada_ruta_id' => $this->jornada_ruta_id,
            'pedido_id' => $this->pedido_id,

            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'producto_id' => $item->producto_id,
                'producto' => $item->relationLoaded('producto') ? $item->producto->nombre : null,
                'cantidad' => $item->cantidad,
                'precio_unitario' => $item->precio_unitario,
                'costo_unitario' => $request->user()?->esAdmin() ? $item->costo_unitario : null,
                'descuento' => $item->descuento,
                'importe' => $item->importe,
            ])),

            'notas' => $this->notas,
            'motivo_anulacion' => $this->motivo_anulacion,
            'creada_en_dispositivo_at' => $this->creada_en_dispositivo_at,
            'creada_en' => $this->created_at,
        ];
    }
}
