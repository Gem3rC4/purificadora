<?php

namespace App\Http\Resources\V1;

use App\Models\Vehiculo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Vehiculo */
class VehiculoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'placa' => $this->placa,
            'capacidad_garrafones' => $this->capacidad_garrafones,
            'activo' => $this->activo,
        ];
    }
}
