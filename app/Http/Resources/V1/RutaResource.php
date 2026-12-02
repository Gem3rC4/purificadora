<?php

namespace App\Http\Resources\V1;

use App\Models\Ruta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Ruta */
class RutaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'activo' => $this->activo,
            'repartidor' => $this->whenLoaded('repartidor', fn () => $this->repartidor ? [
                'id' => $this->repartidor->id,
                'nombre' => $this->repartidor->nombre,
            ] : null),
            'clientes' => $this->whenCounted('clientes'),
        ];
    }
}
