<?php

namespace App\Http\Resources\V1;

use App\Models\CategoriaGasto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CategoriaGasto */
class CategoriaGastoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'es_de_ruta' => $this->es_de_ruta,
            'activo' => $this->activo,
        ];
    }
}
