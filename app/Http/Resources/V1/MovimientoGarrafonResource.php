<?php

namespace App\Http\Resources\V1;

use App\Models\MovimientoGarrafon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MovimientoGarrafon */
class MovimientoGarrafonResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'fecha_hora' => $this->fecha_hora,
            'tipo' => $this->tipo,
            'cantidad' => $this->cantidad,
            'saldo_anterior' => $this->saldo_anterior,
            'saldo_nuevo' => $this->saldo_nuevo,
            'concepto' => $this->concepto,
            'monto_cobrado' => $this->monto_cobrado,
            'monto_deposito' => $this->monto_deposito,
            'venta_id' => $this->venta_id,
            'jornada_ruta_id' => $this->jornada_ruta_id,
            'cliente' => $this->whenLoaded('cliente', fn () => [
                'id' => $this->cliente->id,
                'nombre' => $this->cliente->nombre,
                'garrafones_prestados' => $this->cliente->garrafones_prestados,
                'deposito_en_garantia' => $this->cliente->deposito_en_garantia,
            ]),
        ];
    }
}
