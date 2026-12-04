<?php

namespace App\Http\Resources\V1;

use App\Models\VisitaRuta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin VisitaRuta */
class VisitaRutaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'jornada_ruta_id' => $this->jornada_ruta_id,
            'cliente_id' => $this->cliente_id,
            'cliente' => $this->whenLoaded('cliente', fn () => [
                'id' => $this->cliente->id,
                'nombre' => $this->cliente->nombre,
                'direccion' => $this->cliente->direccion,
            ]),
            'resultado' => $this->resultado,
            'nota' => $this->nota,
            'venta_id' => $this->venta_id,
            'hora' => $this->hora,
        ];
    }
}
