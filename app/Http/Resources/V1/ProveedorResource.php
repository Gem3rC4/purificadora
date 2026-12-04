<?php

namespace App\Http\Resources\V1;

use App\Models\Proveedor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Proveedor */
class ProveedorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'nit' => $this->nit,
            'telefono' => $this->telefono,
            'contacto' => $this->contacto,
            'direccion' => $this->direccion,
            'dias_credito' => $this->dias_credito,
            'notas' => $this->notas,
            'activo' => $this->activo,
            // Lo que se le debe, cuando la consulta lo trajo.
            'saldo' => $this->when(
                array_key_exists('saldo', $this->resource->getAttributes()),
                fn () => round((float) $this->saldo, 2),
            ),
        ];
    }
}
