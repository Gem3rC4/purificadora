<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\JornadaRutaResource;
use App\Http\Resources\V1\PedidoResource;
use App\Models\Cliente;
use App\Models\Gasto;
use App\Models\JornadaRuta;
use App\Models\MovimientoCredito;
use App\Models\MovimientoGarrafon;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\VentaItem;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;

/**
 * Todo lo que la pantalla de inicio enseña de un vistazo, en una sola
 * petición: los cuatro indicadores, las rutas de hoy con su cuadre, las
 * alertas, la gráfica de la semana y los pedidos pendientes.
 */
class InicioController extends Controller
{
    private const DIAS_PARA_RECLAMAR_GARRAFON = 30;

    /**
     * A partir de cuándo un cliente se considera perdido.
     *
     * Un mes es lo que aguanta una casa con un garrafón: si lleva más
     * sin pedir, o se fue con otra purificadora o se le olvidó, y en
     * los dos casos conviene que alguien lo llame.
     */
    private const DIAS_SIN_COMPRAR = 30;

    public function __invoke(): JsonResponse
    {
        $hoy = today();

        return response()->json([
            'data' => [
                'fecha' => $hoy->toDateString(),
                'indicadores' => $this->indicadores($hoy),
                'rutas_de_hoy' => JornadaRutaResource::collection(
                    JornadaRuta::with(['ruta', 'repartidor'])
                        ->whereDate('fecha', $hoy)
                        ->where('estado', '!=', JornadaRuta::ESTADO_ANULADA)
                        ->orderBy('ruta_id')
                        ->get(),
                ),
                'alertas' => $this->alertas(),
                'ventas_ultimos_7_dias' => $this->ventasDeLaSemana($hoy),
                'pedidos_pendientes' => PedidoResource::collection(
                    Pedido::with(['cliente', 'ruta', 'items.producto'])
                        ->pendientes()
                        ->orderBy('fecha_entrega')
                        ->limit(10)
                        ->get(),
                ),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function indicadores(Carbon $hoy): array
    {
        $ventasHoy = (float) $this->ventasDelDia($hoy)->sum('total');

        // Se compara contra el mismo día de la semana pasada: un lunes no
        // se parece a un domingo.
        $ventasSemanaPasada = (float) $this->ventasDelDia($hoy->copy()->subWeek())->sum('total');

        $garrafonesHoy = $this->garrafonesVendidos($hoy);
        $porCobrar = (float) Cliente::where('saldo_credito', '>', 0)->sum('saldo_credito');

        $clientesVencidos = MovimientoCredito::query()
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->where('saldo_pendiente', '>', 0)
            ->whereDate('fecha_vencimiento', '<', $hoy)
            ->distinct()
            ->count('cliente_id');

        return [
            'ventas_de_hoy' => [
                'total' => round($ventasHoy, 2),
                'variacion_vs_semana_pasada' => $ventasSemanaPasada > 0
                    ? round((($ventasHoy - $ventasSemanaPasada) / $ventasSemanaPasada) * 100, 1)
                    : null,
            ],
            'garrafones_vendidos' => $garrafonesHoy,
            'creditos_por_cobrar' => [
                'total' => round($porCobrar, 2),
                'clientes_vencidos' => $clientesVencidos,
            ],
            'garrafones_prestados' => [
                'total' => (int) Cliente::sum('garrafones_prestados'),
                'sin_devolver_hace_mucho' => $this->garrafonesSinDevolverHaceMucho(),
            ],
        ];
    }

    /**
     * @return array{total: int, en_ruta: int, en_planta: int}
     */
    private function garrafonesVendidos(Carbon $hoy): array
    {
        $contar = fn (string $canal) => (int) VentaItem::query()
            ->whereIn('producto_id', Producto::withoutGlobalScopes()
                ->where('empresa_id', auth()->user()->empresa_id)
                ->where('tipo', Producto::TIPO_GARRAFON)
                ->select('id'))
            ->whereIn('venta_id', $this->ventasDelDia($hoy)->where('canal', $canal)->select('id'))
            ->sum('cantidad');

        $enRuta = $contar(Venta::CANAL_RUTA);
        $enPlanta = $contar(Venta::CANAL_PLANTA);

        return [
            'total' => $enRuta + $enPlanta,
            'en_ruta' => $enRuta,
            'en_planta' => $enPlanta,
        ];
    }

    /**
     * Garrafones en poder de clientes que no devuelven uno desde hace más
     * de un mes. Es la pérdida silenciosa de una purificadora.
     */
    private function garrafonesSinDevolverHaceMucho(): int
    {
        $corte = today()->subDays(self::DIAS_PARA_RECLAMAR_GARRAFON);

        $conMovimientoReciente = MovimientoGarrafon::query()
            ->where('fecha_hora', '>=', $corte)
            ->distinct()
            ->pluck('cliente_id');

        return (int) Cliente::where('garrafones_prestados', '>', 0)
            ->whereNotIn('id', $conMovimientoReciente)
            ->sum('garrafones_prestados');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function alertas(): array
    {
        $alertas = [];

        foreach (JornadaRuta::with(['ruta', 'repartidor'])->whereDate('fecha', today())->get() as $jornada) {
            if ((float) $jornada->faltante > 0 && ! $jornada->estaCerrada()) {
                $alertas[] = [
                    'tipo' => 'faltante_ruta',
                    'nivel' => 'urgente',
                    'titulo' => "{$jornada->ruta?->nombre} con faltante de Q ".number_format((float) $jornada->faltante, 2),
                    'detalle' => "Revisar cuadre con {$jornada->repartidor?->nombre}",
                    'jornada_ruta_id' => $jornada->id,
                    'ir_a' => "/rutas/jornada/{$jornada->id}",
                ];
            }
        }

        /*
         * La ruta de otro día que nunca se cerró.
         *
         * Mientras siga abierta, sus garrafones no están ni vendidos ni
         * de vuelta en la bodega, y el efectivo de ese día nunca se
         * contó. Además deja amarrados al repartidor y al camión, que
         * no pueden volver a salir.
         */
        $sinCerrar = JornadaRuta::with(['ruta', 'repartidor'])
            ->whereDate('fecha', '<', today())
            ->whereNotIn('estado', [JornadaRuta::ESTADO_CERRADA, JornadaRuta::ESTADO_ANULADA])
            ->orderBy('fecha')
            ->get();

        foreach ($sinCerrar as $jornada) {
            $alertas[] = [
                'tipo' => 'ruta_sin_cerrar',
                'nivel' => 'urgente',
                'titulo' => "{$jornada->ruta?->nombre} quedó sin cerrar del ".$jornada->fecha->format('d/m/Y'),
                'detalle' => "Cuadrar con {$jornada->repartidor?->nombre}: el camión y la ruta siguen ocupados",
                'jornada_ruta_id' => $jornada->id,
                'ir_a' => "/rutas/jornada/{$jornada->id}",
            ];
        }

        $vencidos = MovimientoCredito::query()
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->where('saldo_pendiente', '>', 0)
            ->whereDate('fecha_vencimiento', '<', today());

        $montoVencido = (float) $vencidos->clone()->sum('saldo_pendiente');

        if ($montoVencido > 0) {
            $cuantos = $vencidos->clone()->distinct()->count('cliente_id');
            $primero = Cliente::whereIn('id', $vencidos->clone()->select('cliente_id'))
                ->orderByDesc('saldo_credito')
                ->value('nombre');

            $alertas[] = [
                'tipo' => 'creditos_vencidos',
                'nivel' => 'urgente',
                'titulo' => "{$cuantos} créditos vencidos · Q ".number_format($montoVencido, 2),
                'detalle' => $cuantos > 1
                    ? "{$primero} y ".($cuantos - 1).' más'
                    : $primero,
                'ir_a' => '/creditos',
            ];
        }

        $sinDevolver = $this->garrafonesSinDevolverHaceMucho();

        if ($sinDevolver > 0) {
            $alertas[] = [
                'tipo' => 'garrafones_sin_devolver',
                'nivel' => 'aviso',
                'titulo' => "{$sinDevolver} garrafones sin devolver hace +".self::DIAS_PARA_RECLAMAR_GARRAFON.' días',
                'detalle' => 'Revisar con los clientes antes de perderlos',
                'ir_a' => '/garrafones',
            ];
        }

        $dormidos = $this->clientesQueDejaronDeComprar();

        if ($dormidos > 0) {
            $alertas[] = [
                'tipo' => 'clientes_dormidos',
                'nivel' => 'aviso',
                'titulo' => $dormidos === 1
                    ? 'Un cliente no compra hace +'.self::DIAS_SIN_COMPRAR.' días'
                    : "{$dormidos} clientes no compran hace +".self::DIAS_SIN_COMPRAR.' días',
                'detalle' => $dormidos === 1
                    ? 'Llamarlo antes de darlo por perdido'
                    : 'Llamarlos antes de darlos por perdidos',
                'ir_a' => '/clientes?sin_comprar='.self::DIAS_SIN_COMPRAR,
            ];
        }

        /*
         * Lo que ya se le debió pagar a un proveedor. Se avisa aquí
         * porque nadie entra a «Cuentas por pagar» a diario, y al que
         * le cortan el crédito se queda sin tapones un martes.
         */
        $vencidas = Gasto::query()
            ->where('al_credito', true)
            ->whereNull('fecha_pago')
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<', today())
            ->get();

        if ($vencidas->isNotEmpty()) {
            $cuantas = $vencidas->count();

            $alertas[] = [
                'tipo' => 'cuentas_vencidas',
                'nivel' => 'urgente',
                'titulo' => $cuantas === 1
                    ? 'Una cuenta de proveedor ya se venció'
                    : "{$cuantas} cuentas de proveedores ya se vencieron",
                'detalle' => 'Se deben Q '.number_format((float) $vencidas->sum('monto'), 2),
                'ir_a' => '/gastos/cuentas-por-pagar',
            ];
        }

        $bajoMinimo = Producto::where('controla_existencia', true)
            ->where('activo', true)
            ->where('existencia_minima', '>', 0)
            ->whereColumn('existencia', '<=', 'existencia_minima')
            ->get();

        foreach ($bajoMinimo as $producto) {
            $alertas[] = [
                'tipo' => 'existencia_baja',
                'nivel' => 'aviso',
                'titulo' => "Queda poco de «{$producto->nombre}»",
                'detalle' => "Existencia: {$producto->existencia} · mínimo: {$producto->existencia_minima}",
                'producto_id' => $producto->id,
                'ir_a' => '/bodega',
            ];
        }

        return $alertas;
    }

    /**
     * Cuántos clientes activos llevan más de un mes sin comprar.
     *
     * Se cuenta igual al que nunca compró si ya lleva más de ese tiempo
     * dado de alta: ese también se está perdiendo.
     */
    private function clientesQueDejaronDeComprar(): int
    {
        $corte = today()->subDays(self::DIAS_SIN_COMPRAR);

        return Cliente::activos()
            ->whereDoesntHave('ventas', fn ($v) => $v->activas()->where('fecha_hora', '>=', $corte))
            ->where(function ($q) use ($corte) {
                $q->whereHas('ventas', fn ($v) => $v->activas())
                    ->orWhere('created_at', '<', $corte);
            })
            ->count();
    }

    /**
     * @return list<array{fecha: string, dia: string, total: float}>
     */
    private function ventasDeLaSemana(Carbon $hoy): array
    {
        $desde = $hoy->copy()->subDays(6);

        $porDia = Venta::activas()
            ->whereDate('fecha_hora', '>=', $desde)
            ->whereDate('fecha_hora', '<=', $hoy)
            ->selectRaw('DATE(fecha_hora) as dia, SUM(total) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $dias = [];

        for ($fecha = $desde->copy(); $fecha->lte($hoy); $fecha->addDay()) {
            $clave = $fecha->toDateString();

            $dias[] = [
                'fecha' => $clave,
                'dia' => $fecha->locale('es')->isoFormat('ddd'),
                'total' => round((float) ($porDia[$clave] ?? 0), 2),
            ];
        }

        return $dias;
    }

    /** @return Builder<Venta> */
    private function ventasDelDia(Carbon $fecha)
    {
        return Venta::activas()->whereDate('fecha_hora', $fecha);
    }
}
