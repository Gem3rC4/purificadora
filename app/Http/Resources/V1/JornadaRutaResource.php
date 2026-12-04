<?php

namespace App\Http\Resources\V1;

use App\Models\JornadaRuta;
use App\Models\VisitaRuta;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * La jornada tal como la pide la pantalla de inicio y la de cierre:
 * garrafones por un lado, dinero por otro y el faltante aparte.
 *
 * @mixin JornadaRuta
 */
class JornadaRutaResource extends JsonResource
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
            'hora_salida' => $this->hora_salida,
            'hora_regreso' => $this->hora_regreso,

            'ruta' => $this->whenLoaded('ruta', fn () => [
                'id' => $this->ruta->id,
                'nombre' => $this->ruta->nombre,
            ]),
            'repartidor' => $this->whenLoaded('repartidor', fn () => [
                'id' => $this->repartidor->id,
                'nombre' => $this->repartidor->nombre,
            ]),
            'ayudante' => $this->whenLoaded('ayudante', fn () => $this->ayudante ? [
                'id' => $this->ayudante->id,
                'nombre' => $this->ayudante->nombre,
            ] : null),
            'vehiculo' => $this->whenLoaded('vehiculo', fn () => $this->vehiculo ? [
                'id' => $this->vehiculo->id,
                'nombre' => $this->vehiculo->nombre,
            ] : null),

            'garrafones' => [
                'cargados' => $this->garrafones_cargados,
                'vendidos_contado' => $this->garrafones_vendidos_contado,
                'vendidos_credito' => $this->garrafones_vendidos_credito,
                'regresados' => $this->garrafones_regresados,
                'vacios_recibidos' => $this->vacios_recibidos,
                'vacios_esperados' => $this->vacios_esperados,
                'diferencia' => $this->diferencia_garrafones,
                'cuadra' => $this->diferencia_garrafones === 0,
            ],

            'dinero' => [
                'ventas_contado' => $this->monto_ventas_contado,
                'ventas_credito' => $this->monto_ventas_credito,
                'cobros' => $this->monto_cobros,
                'gastos' => $this->monto_gastos,
                'depositos' => $this->monto_depositos,
                'debe_entregar' => $this->monto_debe_entregar,
                'entregado' => $this->monto_entregado,
                'faltante' => $this->faltante,
                'cuadra' => $this->cuadra(),
            ],

            'resolucion_faltante' => $this->resolucion_faltante,
            'nota_cierre' => $this->nota_cierre,
            'cerrada_at' => $this->cerrada_at,

            'carga' => $this->whenLoaded('carga', fn () => $this->carga->map(fn ($fila) => [
                'producto_id' => $fila->producto_id,
                'producto' => $fila->relationLoaded('producto') ? $fila->producto->nombre : null,
                'cargada' => $fila->cantidad_cargada,
                'recargada' => $fila->cantidad_recargada,
                'vendida' => $fila->cantidad_vendida,
                'regresada' => $fila->cantidad_regresada,
                'esperada' => $fila->cantidadEsperada(),
                'diferencia' => $fila->diferencia,
            ])),

            'conteo_efectivo' => $this->whenLoaded('conteoEfectivo', fn () => $this->conteoEfectivo
                ->sortByDesc('denominacion')
                ->values()
                ->map(fn ($fila) => [
                    'denominacion' => $fila->denominacion,
                    'cantidad' => $fila->cantidad,
                    'subtotal' => $fila->subtotal,
                ])),

            /*
             * Las paradas del día. Sin esto, un día flojo no se podía
             * explicar: no se sabía si el camión salió poco o si salió
             * y no encontró a nadie en la casa.
             */
            'paradas' => $this->whenLoaded('visitas', fn () => [
                'clientes_en_ruta' => $this->ruta?->clientes_count,
                'atendidas' => $this->visitas
                    ->where('resultado', VisitaRuta::RESULTADO_VISITADO)
                    ->count(),
                'no_estaba' => $this->visitas
                    ->where('resultado', VisitaRuta::RESULTADO_NO_ESTABA)
                    ->count(),
                'no_quiso' => $this->visitas
                    ->where('resultado', VisitaRuta::RESULTADO_NO_QUISO)
                    ->count(),
                'otro' => $this->visitas
                    ->where('resultado', VisitaRuta::RESULTADO_OTRO)
                    ->count(),
                'detalle' => VisitaRutaResource::collection($this->visitas->sortBy('hora')->values()),
            ]),

            'ventas' => VentaResource::collection($this->whenLoaded('ventas')),
        ];
    }
}
