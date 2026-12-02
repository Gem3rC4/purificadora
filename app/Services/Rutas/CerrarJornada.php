<?php

namespace App\Services\Rutas;

use App\Exceptions\ReglaDeNegocio;
use App\Models\DescuentoEmpleado;
use App\Models\JornadaRuta;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cierra la jornada y resuelve el faltante.
 *
 * Al cerrar, lo que el camión trajo de vuelta regresa al inventario de
 * planta, y si falta dinero hay que decir qué se hace con él: se le
 * descuenta al repartidor o se asume como pérdida. Nunca se deja sin
 * explicar, porque ahí es donde se pierde el control de la caja.
 */
class CerrarJornada
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function __invoke(JornadaRuta $jornada, array $datos, User $usuario): JornadaRuta
    {
        return DB::transaction(function () use ($jornada, $datos, $usuario) {
            $jornada->refresh();

            if ($jornada->estaCerrada()) {
                throw new ReglaDeNegocio('Esta ruta ya estaba cerrada.');
            }

            if ($jornada->estado !== JornadaRuta::ESTADO_EN_CUADRE) {
                throw new ReglaDeNegocio(
                    'Antes de cerrar hay que registrar el regreso del camión y contar el efectivo.',
                );
            }

            ($this->recalcularJornada)($jornada);
            $jornada->refresh();

            $faltante = round((float) $jornada->faltante, 2);
            $resolucion = $this->resolverFaltante($jornada, $faltante, $datos);

            $this->devolverProductoAPlanta($jornada, $usuario);

            if ($resolucion === JornadaRuta::RESOLUCION_DESCUENTO) {
                $this->descontarAlRepartidor($jornada, $faltante, $datos, $usuario);
            }

            $jornada->fill([
                'estado' => JornadaRuta::ESTADO_CERRADA,
                'resolucion_faltante' => $resolucion,
                'nota_cierre' => $datos['nota_cierre'] ?? null,
                'cerrada_por' => $usuario->id,
                'cerrada_at' => now(),
            ])->save();

            return ($this->recalcularJornada)($jornada)
                ->load('ruta', 'repartidor', 'carga.producto', 'conteoEfectivo');
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function resolverFaltante(JornadaRuta $jornada, float $faltante, array $datos): ?string
    {
        // Sin faltante no hay nada que decidir: la ruta cuadró.
        if (abs($faltante) < 0.01) {
            return null;
        }

        // Si sobró dinero no se le cobra a nadie; queda la nota del cierre.
        if ($faltante < 0) {
            return null;
        }

        $resolucion = $datos['resolucion_faltante'] ?? null;

        $permitidas = [
            JornadaRuta::RESOLUCION_DESCUENTO,
            JornadaRuta::RESOLUCION_PERDIDA,
        ];

        if (! in_array($resolucion, $permitidas, true)) {
            $monto = number_format($faltante, 2);

            throw new ReglaDeNegocio(
                "Faltan Q {$monto}. Indique si se le descuentan al repartidor o se asumen como pérdida.",
                'resolucion_faltante',
            );
        }

        if ($resolucion === JornadaRuta::RESOLUCION_PERDIDA && blank($datos['nota_cierre'] ?? null)) {
            throw new ReglaDeNegocio(
                'Para cerrar un faltante como pérdida justificada hay que escribir el motivo.',
                'nota_cierre',
            );
        }

        unset($jornada);

        return $resolucion;
    }

    /** Lo que no se vendió vuelve a la bodega. */
    private function devolverProductoAPlanta(JornadaRuta $jornada, User $usuario): void
    {
        foreach ($jornada->carga()->get() as $linea) {
            if ($linea->cantidad_regresada <= 0) {
                continue;
            }

            $producto = Producto::lockForUpdate()->find($linea->producto_id);

            if (! $producto?->controla_existencia) {
                continue;
            }

            $anterior = (float) $producto->existencia;
            $nueva = $anterior + $linea->cantidad_regresada;

            $producto->update(['existencia' => $nueva]);

            MovimientoInventario::create([
                'empresa_id' => $jornada->empresa_id,
                'producto_id' => $producto->id,
                'fecha_hora' => now(),
                'tipo' => MovimientoInventario::TIPO_RETORNO_RUTA,
                'cantidad' => $linea->cantidad_regresada,
                'existencia_anterior' => $anterior,
                'existencia_nueva' => $nueva,
                'jornada_ruta_id' => $jornada->id,
                'concepto' => 'Retorno de ruta',
                'registrado_por' => $usuario->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function descontarAlRepartidor(JornadaRuta $jornada, float $faltante, array $datos, User $usuario): void
    {
        DescuentoEmpleado::create([
            'empresa_id' => $jornada->empresa_id,
            'empleado_id' => $jornada->repartidor_id,
            'fecha' => $jornada->fecha,
            'tipo' => DescuentoEmpleado::TIPO_FALTANTE,
            'concepto' => 'Faltante del cuadre del '.$jornada->fecha->format('d/m/Y'),
            'monto' => $faltante,
            'jornada_ruta_id' => $jornada->id,
            'estado' => 'pendiente',
            'registrado_por' => $usuario->id,
            'nota' => $datos['nota_cierre'] ?? null,
        ]);
    }
}
