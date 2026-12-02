<?php

namespace App\Http\Resources\V1;

use App\Models\Empleado;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Empleado */
class EmpleadoResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $esAdmin = $request->user()?->esAdmin();

        return [
            'id' => $this->id,
            'nombre' => $this->nombre,
            'puesto' => $this->puesto,
            'telefono' => $this->telefono,
            'dpi' => $this->when($esAdmin, $this->dpi),
            'direccion' => $this->when($esAdmin, $this->direccion),
            'fecha_ingreso' => $this->fecha_ingreso,
            'fecha_baja' => $this->fecha_baja,
            // El sueldo solo lo ve el dueño, no el resto del personal.
            'salario_base' => $this->when($esAdmin, $this->salario_base),
            'comision_por_garrafon' => $this->when($esAdmin, $this->comision_por_garrafon),
            'activo' => $this->activo,
            'usuario_id' => $this->user_id,
            'descuentos_pendientes' => $this->when(
                $this->relationLoaded('descuentos'),
                fn () => (float) $this->descuentos->where('estado', 'pendiente')->sum('monto'),
            ),
        ];
    }
}
