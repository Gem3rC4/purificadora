<?php

namespace App\Http\Resources\V1;

use App\Models\Empresa;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Empresa */
class EmpresaResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'nombre_comercial' => $this->nombre_comercial,
            'nit' => $this->nit,
            'telefono' => $this->telefono,
            'email' => $this->email,
            'direccion' => $this->direccion,
            'municipio' => $this->municipio,
            'departamento' => $this->departamento,
            'simbolo_moneda' => $this->simbolo_moneda,
            'moneda' => $this->moneda,
            'activo' => $this->activo,
            // Cuánto deja el cliente en garantía por cada garrafón.
            'deposito_por_garrafon' => round((float) $this->config('deposito_por_garrafon', 0), 2),
        ];
    }
}
