<?php

namespace App\Http\Resources\V1;

use App\Models\Cobro;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Cobro */
class CobroResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'uuid' => $this->uuid,
            'numero' => $this->numero,
            'fecha_hora' => $this->fecha_hora,
            'monto' => $this->monto,
            'forma_pago' => $this->forma_pago,
            'referencia' => $this->referencia,
            'estado' => $this->estado,
            'nota' => $this->nota,
            'jornada_ruta_id' => $this->jornada_ruta_id,

            'cliente' => $this->whenLoaded('cliente', fn () => [
                'id' => $this->cliente->id,
                'nombre' => $this->cliente->nombre,
                'saldo_credito' => $this->cliente->saldo_credito,
            ]),

            // A qué facturas se aplicó este abono.
            'aplicaciones' => $this->whenLoaded('aplicaciones', fn () => $this->aplicaciones->map(
                fn ($aplicacion) => [
                    'movimiento_cargo_id' => $aplicacion->movimiento_cargo_id,
                    'concepto' => $aplicacion->relationLoaded('cargo')
                        ? $aplicacion->cargo?->concepto
                        : null,
                    'monto_aplicado' => $aplicacion->monto_aplicado,
                ],
            )),
        ];
    }
}
