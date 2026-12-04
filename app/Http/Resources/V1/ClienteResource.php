<?php

namespace App\Http\Resources\V1;

use App\Models\Cliente;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** @mixin Cliente */
class ClienteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'codigo' => $this->codigo,
            'nombre' => $this->nombre,
            'tipo' => $this->tipo,
            'nit' => $this->nit,
            'telefono' => $this->telefono,
            'telefono_alterno' => $this->telefono_alterno,
            'direccion' => $this->direccion,
            'referencia' => $this->referencia,
            'municipio' => $this->municipio,
            'latitud' => $this->latitud,
            'longitud' => $this->longitud,
            'ruta_id' => $this->ruta_id,
            'ruta' => $this->whenLoaded('ruta', fn () => [
                'id' => $this->ruta->id,
                'nombre' => $this->ruta->nombre,
            ]),
            'orden_en_ruta' => $this->orden_en_ruta,

            'credito' => [
                'permite' => $this->permite_credito,
                'limite' => $this->limite_credito,
                'saldo' => $this->saldo_credito,
                'disponible' => $this->creditoDisponible(),
                'dias' => $this->dias_credito,
                'vencido' => $this->when(
                    $this->relationLoaded('cargosVencidos'),
                    fn () => (float) $this->cargosVencidos->sum('saldo_pendiente'),
                ),
            ],

            'garrafones_prestados' => $this->garrafones_prestados,
            'deposito_en_garantia' => $this->deposito_en_garantia,
            'limite_garrafones_prestados' => $this->limite_garrafones_prestados,
            // Solo vienen en el listado de garrafones prestados.
            'dias_sin_movimiento' => $this->when(
                $this->resource->offsetExists('ultimo_movimiento'),
                fn () => $this->dias_sin_movimiento,
            ),
            'ultimo_movimiento' => $this->when(
                $this->resource->offsetExists('ultimo_movimiento'),
                fn () => $this->ultimo_movimiento,
            ),

            /*
             * Cuándo fue la última vez que compró. Es lo que delata al
             * cliente que se fue con la competencia sin avisar.
             */
            // array_key_exists y no offsetExists: el cliente que nunca
            // ha comprado trae el campo en nulo, y offsetExists lo daría
            // por ausente, que es justo lo contrario de lo que pasa.
            'ultima_compra' => $this->when(
                array_key_exists('ultima_compra', $this->resource->getAttributes()),
                fn () => $this->ultima_compra,
            ),
            'dias_sin_comprar' => $this->when(
                array_key_exists('ultima_compra', $this->resource->getAttributes()),
                fn () => $this->ultima_compra
                    ? (int) Carbon::parse($this->ultima_compra)->startOfDay()->diffInDays(today())
                    : null,
            ),

            'precios_especiales' => PrecioClienteResource::collection(
                $this->whenLoaded('precios'),
            ),

            'notas' => $this->notas,
            'activo' => $this->activo,
            'creado_en' => $this->created_at,
            'actualizado_en' => $this->updated_at,
        ];
    }
}
