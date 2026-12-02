<?php

namespace App\Http\Resources\V1;

use App\Models\MovimientoCredito;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MovimientoCredito */
class MovimientoCreditoResource extends JsonResource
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
            'concepto' => $this->concepto,
            'monto' => $this->monto,
            'saldo_anterior' => $this->saldo_anterior,
            'saldo_nuevo' => $this->saldo_nuevo,
            'saldo_pendiente' => $this->saldo_pendiente,
            'fecha_vencimiento' => $this->fecha_vencimiento,
            'vencido' => $this->estaVencido(),
            'dias_de_atraso' => $this->estaVencido()
                ? $this->fecha_vencimiento->diffInDays(today())
                : 0,
            'venta_id' => $this->venta_id,
            'cobro_id' => $this->cobro_id,
        ];
    }
}
