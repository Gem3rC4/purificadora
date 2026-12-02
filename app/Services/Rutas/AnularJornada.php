<?php

namespace App\Services\Rutas;

use App\Exceptions\ReglaDeNegocio;
use App\Models\JornadaRuta;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Anula una ruta que salió por error y no llegó a vender nada. Todo lo
 * que se había subido al camión vuelve a la bodega.
 */
class AnularJornada
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    public function __invoke(JornadaRuta $jornada, string $motivo, User $usuario): JornadaRuta
    {
        return DB::transaction(function () use ($jornada, $motivo, $usuario) {
            $jornada->refresh();

            if ($jornada->estado === JornadaRuta::ESTADO_ANULADA) {
                throw new ReglaDeNegocio('Esa ruta ya estaba anulada.');
            }

            if ($jornada->estaCerrada()) {
                throw new ReglaDeNegocio('Una ruta cerrada no se anula: reábrala primero.');
            }

            if ($jornada->ventas()->activas()->exists()) {
                throw new ReglaDeNegocio(
                    'Esta ruta ya tiene ventas registradas. Anule las ventas antes de anular la ruta.',
                );
            }

            $this->devolverCargaCompleta($jornada, $usuario);

            $jornada->fill([
                'estado' => JornadaRuta::ESTADO_ANULADA,
                'nota_cierre' => 'Anulada: '.$motivo,
                'cerrada_por' => $usuario->id,
                'cerrada_at' => now(),
            ])->save();

            return ($this->recalcularJornada)($jornada)
                ->load('ruta', 'repartidor', 'carga.producto');
        });
    }

    private function devolverCargaCompleta(JornadaRuta $jornada, User $usuario): void
    {
        foreach ($jornada->carga()->get() as $linea) {
            $cantidad = $linea->cantidad_cargada + $linea->cantidad_recargada;

            if ($cantidad <= 0) {
                continue;
            }

            $producto = Producto::lockForUpdate()->find($linea->producto_id);

            if ($producto?->controla_existencia) {
                $anterior = (float) $producto->existencia;
                $nueva = $anterior + $cantidad;

                $producto->update(['existencia' => $nueva]);

                MovimientoInventario::create([
                    'empresa_id' => $jornada->empresa_id,
                    'producto_id' => $producto->id,
                    'fecha_hora' => now(),
                    'tipo' => MovimientoInventario::TIPO_RETORNO_RUTA,
                    'cantidad' => $cantidad,
                    'existencia_anterior' => $anterior,
                    'existencia_nueva' => $nueva,
                    'jornada_ruta_id' => $jornada->id,
                    'concepto' => 'Anulación de la ruta',
                    'registrado_por' => $usuario->id,
                ]);
            }

            $linea->update(['cantidad_regresada' => $cantidad]);
        }
    }
}
