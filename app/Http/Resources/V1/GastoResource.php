<?php

namespace App\Http\Resources\V1;

use App\Models\Gasto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Gasto */
class GastoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'fecha' => $this->fecha,
            'descripcion' => $this->descripcion,
            'monto' => $this->monto,
            'con_comprobante' => $this->con_comprobante,
            'numero_comprobante' => $this->numero_comprobante,
            'proveedor' => $this->proveedor,
            'forma_pago' => $this->forma_pago,
            'pagado_de_caja' => $this->pagado_de_caja,
            'nota' => $this->nota,
            'jornada_ruta_id' => $this->jornada_ruta_id,

            'categoria' => $this->whenLoaded('categoria', fn () => $this->categoria ? [
                'id' => $this->categoria->id,
                'nombre' => $this->categoria->nombre,
                'es_de_ruta' => $this->categoria->es_de_ruta,
            ] : null),

            'empleado' => $this->whenLoaded('empleado', fn () => $this->empleado ? [
                'id' => $this->empleado->id,
                'nombre' => $this->empleado->nombre,
            ] : null),

            'vehiculo' => $this->whenLoaded('vehiculo', fn () => $this->vehiculo ? [
                'id' => $this->vehiculo->id,
                'nombre' => $this->vehiculo->nombre,
            ] : null),
        ];
    }
}
