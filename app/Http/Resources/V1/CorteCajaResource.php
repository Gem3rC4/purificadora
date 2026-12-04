<?php

namespace App\Http\Resources\V1;

use App\Models\CorteCaja;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin CorteCaja */
class CorteCajaResource extends JsonResource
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
            'estado' => $this->estado,

            'dinero' => [
                'fondo_inicial' => $this->fondo_inicial,
                'ventas_contado' => $this->monto_ventas_contado,
                'cobros' => $this->monto_cobros,
                'depositos' => $this->monto_depositos,
                'gastos' => $this->monto_gastos,
                'debe_haber' => $this->monto_debe_haber,
                'contado' => $this->monto_contado,
                'faltante' => $this->faltante,
                'cuadra' => $this->cuadra(),
            ],

            'conteo' => $this->whenLoaded('conteo', fn () => $this->conteo
                ->sortByDesc('denominacion')
                ->values()
                ->map(fn ($linea) => [
                    'denominacion' => $linea->denominacion,
                    'cantidad' => $linea->cantidad,
                    'subtotal' => $linea->subtotal,
                ])),

            'resolucion_faltante' => $this->resolucion_faltante,
            'nota_cierre' => $this->nota_cierre,
            'cerrada_at' => $this->cerrada_at,

            'responsable' => $this->whenLoaded('responsable', fn () => $this->responsable ? [
                'id' => $this->responsable->id,
                'nombre' => $this->responsable->nombre,
            ] : null),

            'cerrada_por' => $this->whenLoaded('cerradaPor', fn () => $this->cerradaPor ? [
                'id' => $this->cerradaPor->id,
                'nombre' => $this->cerradaPor->name,
            ] : null),
        ];
    }
}
