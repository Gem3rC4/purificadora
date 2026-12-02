<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UsuarioResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->name,
            'email' => $this->email,
            'rol' => $this->rol,
            'telefono' => $this->telefono,
            'activo' => $this->activo,
            'empleado_id' => $this->whenLoaded('empleado', fn () => $this->empleado?->id),
            'empresa' => $this->whenLoaded('empresa', fn () => [
                'id' => $this->empresa->id,
                'nombre' => $this->empresa->nombre,
                'nombre_comercial' => $this->empresa->nombre_comercial,
                'simbolo_moneda' => $this->empresa->simbolo_moneda,
            ]),
        ];
    }
}
