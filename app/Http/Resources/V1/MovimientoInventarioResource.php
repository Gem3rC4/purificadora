<?php

namespace App\Http\Resources\V1;

use App\Models\MovimientoInventario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MovimientoInventario */
class MovimientoInventarioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fecha_hora' => $this->fecha_hora,
            'tipo' => $this->tipo,
            'cantidad' => $this->cantidad,
            'existencia_anterior' => $this->existencia_anterior,
            'existencia_nueva' => $this->existencia_nueva,
            'costo_unitario' => $this->when($request->user()?->esAdmin(), $this->costo_unitario),
            'concepto' => $this->concepto,
            'venta_id' => $this->venta_id,
            'jornada_ruta_id' => $this->jornada_ruta_id,
            'producto' => $this->whenLoaded('producto', fn () => [
                'id' => $this->producto->id,
                'nombre' => $this->producto->nombre,
                'existencia' => $this->producto->existencia,
            ]),
        ];
    }
}
