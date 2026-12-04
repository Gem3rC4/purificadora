<?php

namespace App\Http\Resources\V1;

use App\Models\Bitacora;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Bitacora */
class BitacoraResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fecha_hora' => $this->fecha_hora,
            'accion' => $this->accion,
            'sobre' => $this->sobre,
            'registro_id' => $this->registro_id,
            'titulo' => $this->titulo,
            'cambios' => $this->cambios,
            'ip' => $this->ip,
            'usuario' => $this->whenLoaded('usuario', fn () => $this->usuario ? [
                'id' => $this->usuario->id,
                'nombre' => $this->usuario->name,
                'rol' => $this->usuario->rol,
            ] : null),
        ];
    }
}
