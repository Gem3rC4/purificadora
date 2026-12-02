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
 * Reabre una ruta ya cerrada, para corregir un conteo mal hecho o anotar
 * una venta que el celular no alcanzó a sincronizar.
 *
 * Deshace el retorno de producto a la bodega y el descuento al repartidor,
 * si lo hubo. Queda escrito quién la reabrió y por qué, porque es la
 * operación que más se puede prestar para tapar un faltante.
 */
class ReabrirJornada
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    public function __invoke(JornadaRuta $jornada, string $motivo, User $usuario): JornadaRuta
    {
        return DB::transaction(function () use ($jornada, $motivo, $usuario) {
            $jornada->refresh();

            if (! $jornada->estaCerrada()) {
                throw new ReglaDeNegocio('Esa ruta no está cerrada.');
            }

            $this->deshacerRetornoAPlanta($jornada, $usuario);
            $this->anularDescuentoPendiente($jornada);

            $nota = trim(sprintf(
                "%s\nReabierta por %s el %s: %s",
                $jornada->nota_cierre ?? '',
                $usuario->name,
                now()->format('d/m/Y H:i'),
                $motivo,
            ));

            $jornada->fill([
                'estado' => JornadaRuta::ESTADO_EN_CUADRE,
                'resolucion_faltante' => null,
                'nota_cierre' => $nota,
                'cerrada_por' => null,
                'cerrada_at' => null,
            ])->save();

            return ($this->recalcularJornada)($jornada)
                ->load('ruta', 'repartidor', 'carga.producto', 'conteoEfectivo');
        });
    }

    /** El producto vuelve a estar "en el camión" mientras se corrige. */
    private function deshacerRetornoAPlanta(JornadaRuta $jornada, User $usuario): void
    {
        $retornos = MovimientoInventario::where('jornada_ruta_id', $jornada->id)
            ->where('tipo', MovimientoInventario::TIPO_RETORNO_RUTA)
            ->get();

        foreach ($retornos as $retorno) {
            $producto = Producto::lockForUpdate()->find($retorno->producto_id);

            if (! $producto) {
                continue;
            }

            $cantidad = (float) $retorno->cantidad;
            $anterior = (float) $producto->existencia;
            $nueva = $anterior - $cantidad;

            $producto->update(['existencia' => $nueva]);

            MovimientoInventario::create([
                'empresa_id' => $jornada->empresa_id,
                'producto_id' => $producto->id,
                'fecha_hora' => now(),
                'tipo' => MovimientoInventario::TIPO_SALIDA_RUTA,
                'cantidad' => -$cantidad,
                'existencia_anterior' => $anterior,
                'existencia_nueva' => $nueva,
                'jornada_ruta_id' => $jornada->id,
                'concepto' => 'Reapertura del cuadre',
                'registrado_por' => $usuario->id,
            ]);

            $retorno->delete();
        }
    }

    /**
     * Un faltante que ya se le cobró en planilla no se borra: solo se
     * retira el que seguía pendiente.
     */
    private function anularDescuentoPendiente(JornadaRuta $jornada): void
    {
        DescuentoEmpleado::where('jornada_ruta_id', $jornada->id)
            ->where('tipo', DescuentoEmpleado::TIPO_FALTANTE)
            ->where('estado', 'pendiente')
            ->delete();
    }
}
