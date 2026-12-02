<?php

namespace App\Services\Rutas;

use App\Exceptions\ReglaDeNegocio;
use App\Models\ConteoEfectivo;
use App\Models\JornadaRuta;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * El camión regresó: se cuenta lo que trae de vuelta y el efectivo.
 *
 * Esto todavía no cierra la jornada. Deja la cuenta hecha para que el
 * dueño vea el faltante y decida qué hacer con él, que es la pantalla de
 * cuadre.
 */
class RegistrarRegreso
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function __invoke(JornadaRuta $jornada, array $datos, User $usuario): JornadaRuta
    {
        return DB::transaction(function () use ($jornada, $datos, $usuario) {
            $jornada->refresh();

            $jornada->exigirQuePuedaOperarla($usuario);

            if ($jornada->estaCerrada()) {
                throw new ReglaDeNegocio(
                    'Esta ruta ya está cerrada. Reábrala si necesita corregir el conteo.',
                );
            }

            $this->guardarRegresoDeProducto($jornada, $datos['regreso'] ?? []);
            $entregado = $this->guardarConteo($jornada, $datos['conteo'] ?? []);

            $jornada->fill([
                'hora_regreso' => $datos['hora_regreso'] ?? now(),
                'monto_entregado' => $entregado,
                'estado' => JornadaRuta::ESTADO_EN_CUADRE,
            ])->save();

            return ($this->recalcularJornada)($jornada)
                ->load('ruta', 'repartidor', 'carga.producto', 'conteoEfectivo');
        });
    }

    /**
     * @param  list<array{producto_id: int, cantidad: int}>  $regreso
     */
    private function guardarRegresoDeProducto(JornadaRuta $jornada, array $regreso): void
    {
        $porProducto = [];

        foreach ($regreso as $fila) {
            $porProducto[$fila['producto_id']] = (int) $fila['cantidad'];
        }

        // Lo que no se menciona se da por no regresado: el repartidor tiene
        // que contar todo el camión, no solo lo que le conviene.
        foreach ($jornada->carga()->with('producto')->get() as $linea) {
            $cantidad = $porProducto[$linea->producto_id] ?? 0;
            $cabenEnElCamion = $linea->cantidad_cargada + $linea->cantidad_recargada - $linea->cantidad_vendida;

            // Un dedazo (900 en vez de 90) acabaría inflando la bodega al
            // cerrar, con un movimiento de inventario que respalda el error.
            if ($cantidad > max($cabenEnElCamion, 0)) {
                throw new ReglaDeNegocio(sprintf(
                    'No pueden regresar %d de «%s»: salieron %d y se vendieron %d, así que a lo sumo vuelven %d.',
                    $cantidad,
                    $linea->producto?->nombre ?? 'ese producto',
                    $linea->cantidad_cargada + $linea->cantidad_recargada,
                    $linea->cantidad_vendida,
                    max($cabenEnElCamion, 0),
                ), 'regreso');
            }

            $linea->cantidad_regresada = $cantidad;
            $linea->save();
        }
    }

    /**
     * Guarda el conteo de billetes y devuelve el total entregado.
     *
     * @param  list<array{denominacion: float, cantidad: int}>  $conteo
     */
    private function guardarConteo(JornadaRuta $jornada, array $conteo): float
    {
        $jornada->conteoEfectivo()->delete();

        $total = 0.0;

        foreach ($conteo as $fila) {
            $denominacion = (float) $fila['denominacion'];
            $cantidad = (int) $fila['cantidad'];

            if ($cantidad <= 0) {
                continue;
            }

            $subtotal = round($denominacion * $cantidad, 2);
            $total += $subtotal;

            ConteoEfectivo::create([
                'jornada_ruta_id' => $jornada->id,
                'denominacion' => $denominacion,
                'cantidad' => $cantidad,
                'subtotal' => $subtotal,
            ]);
        }

        return round($total, 2);
    }
}
