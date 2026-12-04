<?php

namespace App\Services\Rutas;

use App\Models\CargaJornada;
use App\Models\Cobro;
use App\Models\Gasto;
use App\Models\JornadaRuta;
use App\Models\MovimientoGarrafon;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\VentaItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vuelve a calcular los totales de una jornada a partir de sus ventas,
 * cobros y gastos.
 *
 * Se recalcula entero en vez de ir sumando poco a poco: así una venta
 * anulada, una corregida o una que llegó tarde desde el celular nunca
 * dejan el cuadre torcido.
 */
class RecalcularJornada
{
    public function __invoke(JornadaRuta $jornada): JornadaRuta
    {
        return DB::transaction(function () use ($jornada) {
            $jornada->refresh();

            $this->recalcularCarga($jornada);
            $this->recalcularGarrafones($jornada);
            $this->recalcularDinero($jornada);

            $jornada->save();

            return $jornada;
        });
    }

    /** Cuánto se vendió de cada producto frente a lo que salió cargado. */
    private function recalcularCarga(JornadaRuta $jornada): void
    {
        $vendidoPorProducto = VentaItem::query()
            ->selectRaw('producto_id, SUM(cantidad) as total')
            ->whereIn('venta_id', $this->ventasActivas($jornada)->select('id'))
            ->groupBy('producto_id')
            ->pluck('total', 'producto_id');

        // Un producto vendido que no salió cargado no se rechaza: se le crea
        // la fila para que la diferencia aparezca en el cuadre.
        foreach ($vendidoPorProducto as $productoId => $cantidad) {
            CargaJornada::firstOrCreate(
                ['jornada_ruta_id' => $jornada->id, 'producto_id' => $productoId],
            );
            unset($cantidad);
        }

        foreach ($jornada->carga()->get() as $carga) {
            $carga->cantidad_vendida = (int) ($vendidoPorProducto[$carga->producto_id] ?? 0);
            $carga->diferencia = $carga->cantidadEsperada() - $carga->cantidad_regresada;
            $carga->save();
        }
    }

    /** Garrafones que salieron, se vendieron y volvieron. */
    private function recalcularGarrafones(JornadaRuta $jornada): void
    {
        $idsGarrafon = Producto::withoutGlobalScopes()
            ->where('empresa_id', $jornada->empresa_id)
            ->where('tipo', Producto::TIPO_GARRAFON)
            ->pluck('id');

        $carga = $jornada->carga()->whereIn('producto_id', $idsGarrafon)->get();

        $jornada->garrafones_cargados = (int) $carga->sum(
            fn (CargaJornada $fila) => $fila->cantidad_cargada + $fila->cantidad_recargada,
        );
        $jornada->garrafones_regresados = (int) $carga->sum('cantidad_regresada');

        $contado = $this->garrafonesVendidos($jornada, $idsGarrafon, credito: false);
        $credito = $this->garrafonesVendidos($jornada, $idsGarrafon, credito: true);

        $jornada->garrafones_vendidos_contado = $contado;
        $jornada->garrafones_vendidos_credito = $credito;

        $jornada->vacios_recibidos = (int) $this->ventasActivas($jornada)->sum('envases_recibidos');
        $jornada->vacios_esperados = (int) $this->ventasActivas($jornada)->sum('envases_entregados');

        // Lo que salió debe estar vendido o de vuelta en el camión.
        $jornada->diferencia_garrafones = $jornada->garrafones_cargados
            - ($contado + $credito)
            - $jornada->garrafones_regresados;
    }

    /**
     * @param  Collection<int, int>  $idsGarrafon
     */
    private function garrafonesVendidos(JornadaRuta $jornada, $idsGarrafon, bool $credito): int
    {
        return (int) VentaItem::query()
            ->whereIn('producto_id', $idsGarrafon)
            ->whereIn('venta_id', $this->ventasActivas($jornada)
                ->when(
                    $credito,
                    fn ($q) => $q->where('forma_pago', Venta::PAGO_CREDITO),
                    fn ($q) => $q->where('forma_pago', '!=', Venta::PAGO_CREDITO),
                )
                ->select('id'))
            ->sum('cantidad');
    }

    /** El dinero que el repartidor debe entregar al volver. */
    private function recalcularDinero(JornadaRuta $jornada): void
    {
        $jornada->monto_ventas_contado = $this->ventasActivas($jornada)->sum('monto_contado');
        $jornada->monto_ventas_credito = $this->ventasActivas($jornada)->sum('monto_credito');

        // Sin el filtro global y acotando por jornada: el cuadre debe salir
        // igual lo llame una petición, un comando o un trabajo en cola.
        $jornada->monto_cobros = Cobro::withoutGlobalScopes()
            ->where('jornada_ruta_id', $jornada->id)
            ->whereNull('deleted_at')
            ->where('estado', 'activo')
            ->sum('monto');

        // Solo los gastos con comprobante se le reconocen al repartidor.
        $jornada->monto_gastos = Gasto::withoutGlobalScopes()
            ->where('jornada_ruta_id', $jornada->id)
            ->whereNull('deleted_at')
            ->where('con_comprobante', true)
            ->sum('monto');

        // El depósito del envase cobrado en la ruta es efectivo que el
        // repartidor trae; el que devolvió salió de esa misma bolsa.
        $jornada->monto_depositos = MovimientoGarrafon::withoutGlobalScopes()
            ->where('jornada_ruta_id', $jornada->id)
            ->sum('monto_deposito');

        $jornada->monto_debe_entregar = (float) $jornada->monto_ventas_contado
            + (float) $jornada->monto_cobros
            + (float) $jornada->monto_depositos
            - (float) $jornada->monto_gastos;

        // El faltante solo tiene sentido una vez contado el efectivo.
        if (in_array($jornada->estado, [JornadaRuta::ESTADO_EN_CUADRE, JornadaRuta::ESTADO_CERRADA], true)) {
            $jornada->faltante = (float) $jornada->monto_debe_entregar - (float) $jornada->monto_entregado;
        }
    }

    /** @return Builder<Venta> */
    private function ventasActivas(JornadaRuta $jornada)
    {
        return Venta::withoutGlobalScopes()
            ->where('jornada_ruta_id', $jornada->id)
            ->whereNull('deleted_at')
            ->where('estado', Venta::ESTADO_ACTIVA);
    }
}
