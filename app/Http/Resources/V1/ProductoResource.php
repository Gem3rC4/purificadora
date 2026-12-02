<?php

namespace App\Http\Resources\V1;

use App\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Producto */
class ProductoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'nombre' => $this->nombre,
            'tipo' => $this->tipo,
            'unidad' => $this->unidad,
            'precio_base' => $this->precio_base,
            'costo' => $this->when($request->user()?->esAdmin(), $this->costo),
            'retornable' => $this->retornable,
            'vendible' => $this->vendible,
            'controla_existencia' => $this->controla_existencia,
            'existencia' => $this->existencia,
            'existencia_minima' => $this->existencia_minima,
            'bajo_minimo' => $this->controla_existencia
                && (float) $this->existencia_minima > 0
                && (float) $this->existencia <= (float) $this->existencia_minima,
            'activo' => $this->activo,

            // Precio que le toca al cliente pedido en ?cliente_id=, para que
            // la app del repartidor no tenga que calcularlo.
            // Mismo formato que precio_base, para que el frontend no tenga
            // que tratar los dos de distinta manera.
            'precio_para_cliente' => $this->when(
                isset($this->precio_para_cliente),
                fn () => number_format($this->precio_para_cliente, 2, '.', ''),
            ),
        ];
    }
}
