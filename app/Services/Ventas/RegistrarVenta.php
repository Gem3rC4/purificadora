<?php

namespace App\Services\Ventas;

use App\Exceptions\ReglaDeNegocio;
use App\Models\Cliente;
use App\Models\Correlativo;
use App\Models\JornadaRuta;
use App\Models\MovimientoCredito;
use App\Models\MovimientoGarrafon;
use App\Models\MovimientoInventario;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Models\VisitaRuta;
use App\Services\Rutas\AnotarVisita;
use App\Services\Rutas\RecalcularJornada;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Registra una venta de mostrador o de ruta.
 *
 * Todo ocurre dentro de una transacción porque una venta no es solo una
 * fila: mueve inventario, la cuenta del cliente, los garrafones que tiene
 * prestados y el cuadre del repartidor. Si algo falla, no debe quedar nada
 * a medias.
 */
class RegistrarVenta
{
    public function __construct(
        private readonly RecalcularJornada $recalcularJornada,
        private readonly AnotarVisita $anotarVisita,
    ) {}

    public function __invoke(DatosVenta $datos, User $usuario): Venta
    {
        // La app del repartidor puede reintentar el envío al recuperar señal.
        // El uuid lo genera el celular, así que la misma venta nunca entra
        // dos veces.
        if ($datos->uuid && $existente = Venta::where('uuid', $datos->uuid)->first()) {
            return $existente->load('items.producto', 'cliente');
        }

        try {
            return $this->registrar($datos, $usuario);
        } catch (UniqueConstraintViolationException $e) {
            // Dos reintentos del celular llegaron a la vez: el primero ya
            // guardó la venta, así que se devuelve esa.
            $yaGuardada = $datos->uuid ? Venta::where('uuid', $datos->uuid)->first() : null;

            if (! $yaGuardada) {
                throw $e;
            }

            return $yaGuardada->load('items.producto', 'cliente');
        }
    }

    private function registrar(DatosVenta $datos, User $usuario): Venta
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $empresaId = $usuario->empresa_id;
            $cliente = $this->resolverCliente($datos);
            $jornada = $this->resolverJornada($datos, $usuario);

            $lineas = $this->construirLineas($datos, $cliente);
            $totales = $this->calcularTotales($lineas, $datos);
            $pagos = $this->repartirPago($datos, $cliente, $totales['total']);

            $this->validarEnvases($datos, $cliente);

            $venta = Venta::create([
                'uuid' => $datos->uuid,
                'empresa_id' => $empresaId,
                'numero' => Correlativo::siguiente($empresaId, Correlativo::VENTA),
                'cliente_id' => $cliente?->id,
                'jornada_ruta_id' => $jornada?->id,
                'pedido_id' => $datos->pedidoId,
                'fecha_hora' => $datos->fechaHora ?? now(),
                'canal' => $datos->canal,
                'forma_pago' => $datos->formaPago,
                'subtotal' => $totales['subtotal'],
                'descuento' => $totales['descuento'],
                'total' => $totales['total'],
                'monto_contado' => $pagos['contado'],
                'monto_credito' => $pagos['credito'],
                'envases_entregados' => $datos->envasesEntregados,
                'envases_recibidos' => $datos->envasesRecibidos,
                'estado' => Venta::ESTADO_ACTIVA,
                'notas' => $datos->notas,
                'registrado_por' => $usuario->id,
                'creada_en_dispositivo_at' => $datos->creadaEnDispositivoAt,
                'sincronizada_at' => $datos->creadaEnDispositivoAt ? now() : null,
            ]);

            $venta->items()->createMany($lineas);

            $this->descargarInventario($venta, $lineas, $jornada);
            $this->cargarCredito($venta, $cliente, $pagos['credito']);
            $this->moverGarrafones($venta, $cliente, $usuario);
            $this->cerrarPedido($datos, $venta);

            if ($jornada) {
                $this->cerrarLaParada($venta, $jornada, $cliente, $usuario);
                ($this->recalcularJornada)($jornada);
            }

            return $venta->load('items.producto', 'cliente');
        });
    }

    /**
     * Venderle a alguien es haberle pasado: la parada se cierra sola,
     * sin que el repartidor tenga que marcarla aparte.
     */
    private function cerrarLaParada(Venta $venta, JornadaRuta $jornada, ?Cliente $cliente, User $usuario): void
    {
        if (! $cliente) {
            return;
        }

        ($this->anotarVisita)(
            jornada: $jornada,
            cliente: $cliente,
            resultado: VisitaRuta::RESULTADO_VISITADO,
            usuario: $usuario,
            venta: $venta,
            hora: $venta->fecha_hora,
        );
    }

    /** Bloquea la fila del cliente: su saldo y sus garrafones van a cambiar. */
    private function resolverCliente(DatosVenta $datos): ?Cliente
    {
        if (! $datos->clienteId) {
            return null;
        }

        $cliente = Cliente::lockForUpdate()->find($datos->clienteId);

        if (! $cliente) {
            throw new ReglaDeNegocio('El cliente no existe en esta purificadora.', 'cliente_id');
        }

        return $cliente;
    }

    private function resolverJornada(DatosVenta $datos, User $usuario): ?JornadaRuta
    {
        if (! $datos->jornadaRutaId) {
            if ($datos->canal === Venta::CANAL_RUTA) {
                throw new ReglaDeNegocio(
                    'Una venta en ruta necesita la jornada del camión.',
                    'jornada_ruta_id',
                );
            }

            return null;
        }

        $jornada = JornadaRuta::find($datos->jornadaRutaId);

        if (! $jornada) {
            throw new ReglaDeNegocio('La ruta no existe en esta purificadora.', 'jornada_ruta_id');
        }

        $jornada->exigirQuePuedaOperarla($usuario);

        if (in_array($jornada->estado, [JornadaRuta::ESTADO_CERRADA, JornadaRuta::ESTADO_ANULADA], true)) {
            throw new ReglaDeNegocio(
                'Esta ruta ya está cerrada. Pida al administrador que la reabra para registrar la venta.',
                'jornada_ruta_id',
            );
        }

        return $jornada;
    }

    /**
     * El precio lo pone el servidor, no el dispositivo. Si el repartidor
     * cobró otra cosa, la diferencia se guarda como descuento para que
     * quede a la vista en el reporte, en vez de desaparecer dentro del
     * precio.
     *
     * @return list<array<string, mixed>>
     */
    private function construirLineas(DatosVenta $datos, ?Cliente $cliente): array
    {
        $productos = Producto::lockForUpdate()
            ->whereIn('id', array_column($datos->items, 'producto_id'))
            ->get()
            ->keyBy('id');

        $lineas = [];

        foreach ($datos->items as $item) {
            $producto = $productos->get($item['producto_id']);

            if (! $producto) {
                throw new ReglaDeNegocio('Uno de los productos no existe en esta purificadora.', 'items');
            }

            if (! $producto->vendible) {
                throw new ReglaDeNegocio("«{$producto->nombre}» no es un producto de venta.", 'items');
            }

            $cantidad = (int) $item['cantidad'];
            $precioLista = $producto->precioPara($cliente);
            $precioCobrado = isset($item['precio_cobrado'])
                ? (float) $item['precio_cobrado']
                : $precioLista;

            $lineas[] = [
                'producto_id' => $producto->id,
                'cantidad' => $cantidad,
                'precio_unitario' => $precioLista,
                // Se congela el costo de hoy: si mañana sube, el resultado
                // de este mes no debe moverse.
                'costo_unitario' => (float) $producto->costo,
                'descuento' => round(($precioLista - $precioCobrado) * $cantidad, 2),
                'importe' => round($precioCobrado * $cantidad, 2),
            ];
        }

        return $lineas;
    }

    /**
     * @param  list<array<string, mixed>>  $lineas
     * @return array{subtotal: float, descuento: float, total: float}
     */
    private function calcularTotales(array $lineas, DatosVenta $datos): array
    {
        $subtotal = 0.0;
        $descuentoLineas = 0.0;

        foreach ($lineas as $linea) {
            $subtotal += $linea['cantidad'] * $linea['precio_unitario'];
            $descuentoLineas += $linea['descuento'];
        }

        $descuento = round($descuentoLineas + $datos->descuento, 2);
        $total = round($subtotal - $descuento, 2);

        if ($total < 0) {
            throw new ReglaDeNegocio('El descuento no puede ser mayor que la venta.', 'descuento');
        }

        return [
            'subtotal' => round($subtotal, 2),
            'descuento' => $descuento,
            'total' => $total,
        ];
    }

    /**
     * @return array{contado: float, credito: float}
     */
    private function repartirPago(DatosVenta $datos, ?Cliente $cliente, float $total): array
    {
        $pagos = match ($datos->formaPago) {
            Venta::PAGO_CONTADO => ['contado' => $total, 'credito' => 0.0],
            Venta::PAGO_CREDITO => ['contado' => 0.0, 'credito' => $total],
            Venta::PAGO_MIXTO => [
                'contado' => round($datos->montoContado, 2),
                'credito' => round($total - $datos->montoContado, 2),
            ],
            default => throw new ReglaDeNegocio('Forma de pago no reconocida.', 'forma_pago'),
        };

        if ($datos->formaPago === Venta::PAGO_MIXTO
            && ($pagos['contado'] <= 0 || $pagos['credito'] <= 0)) {
            throw new ReglaDeNegocio(
                'En un pago mixto una parte se cobra de contado y la otra queda al crédito.',
                'monto_contado',
            );
        }

        if ($pagos['credito'] <= 0) {
            return $pagos;
        }

        if (! $cliente) {
            throw new ReglaDeNegocio(
                'Para vender al crédito hay que indicar a qué cliente se le fía.',
                'cliente_id',
            );
        }

        if (! $cliente->permite_credito) {
            throw new ReglaDeNegocio(
                "«{$cliente->nombre}» no tiene crédito autorizado.",
                'forma_pago',
            );
        }

        if (! $cliente->tieneLimiteDeCreditoDefinido()) {
            throw new ReglaDeNegocio(
                "«{$cliente->nombre}» tiene el crédito activado pero sin límite. Asígnele uno antes de fiarle.",
                'forma_pago',
            );
        }

        if (! $cliente->tieneCreditoDisponible($pagos['credito'])) {
            $disponible = number_format($cliente->creditoDisponible(), 2);

            throw new ReglaDeNegocio(
                "«{$cliente->nombre}» ya llegó a su límite de crédito. Disponible: Q {$disponible}.",
                'forma_pago',
            );
        }

        return $pagos;
    }

    /**
     * En mostrador la venta sale del inventario de planta. En ruta no: ese
     * producto ya salió cuando se cargó el camión, y lo que corresponde es
     * descontarlo de la carga, que es lo que hace el recálculo de la jornada.
     *
     * @param  list<array<string, mixed>>  $lineas
     */
    private function descargarInventario(Venta $venta, array $lineas, ?JornadaRuta $jornada): void
    {
        if ($jornada || $venta->canal === Venta::CANAL_RUTA) {
            return;
        }

        foreach ($lineas as $linea) {
            $producto = Producto::find($linea['producto_id']);

            if (! $producto?->controla_existencia) {
                continue;
            }

            $anterior = (float) $producto->existencia;
            $nueva = $anterior - $linea['cantidad'];

            $producto->update(['existencia' => $nueva]);

            MovimientoInventario::create([
                'empresa_id' => $venta->empresa_id,
                'producto_id' => $producto->id,
                'fecha_hora' => $venta->fecha_hora,
                'tipo' => MovimientoInventario::TIPO_VENTA_PLANTA,
                'cantidad' => -$linea['cantidad'],
                'existencia_anterior' => $anterior,
                'existencia_nueva' => $nueva,
                'venta_id' => $venta->id,
                'concepto' => "Venta {$venta->numero}",
                'registrado_por' => $venta->registrado_por,
            ]);
        }
    }

    private function cargarCredito(Venta $venta, ?Cliente $cliente, float $monto): void
    {
        if ($monto <= 0 || ! $cliente) {
            return;
        }

        $anterior = (float) $cliente->saldo_credito;
        $nuevo = round($anterior + $monto, 2);

        $cliente->update(['saldo_credito' => $nuevo]);

        MovimientoCredito::create([
            'empresa_id' => $venta->empresa_id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => $venta->fecha_hora,
            'tipo' => MovimientoCredito::TIPO_CARGO,
            'monto' => $monto,
            'saldo_anterior' => $anterior,
            'saldo_nuevo' => $nuevo,
            'saldo_pendiente' => $monto,
            'fecha_vencimiento' => $venta->fecha_hora->copy()->addDays((int) $cliente->dias_credito),
            'venta_id' => $venta->id,
            'concepto' => "Venta {$venta->numero}",
            'registrado_por' => $venta->registrado_por,
        ]);
    }

    /** Sin cliente no hay a quién reclamarle un envase que no volvió. */
    private function validarEnvases(DatosVenta $datos, ?Cliente $cliente): void
    {
        if ($datos->envasesEntregados < 0 || $datos->envasesRecibidos < 0) {
            throw new ReglaDeNegocio('Los envases no pueden ser una cantidad negativa.', 'envases_entregados');
        }

        if ($datos->envasesEntregados !== $datos->envasesRecibidos && ! $cliente) {
            throw new ReglaDeNegocio(
                'Para prestar o recibir garrafones hay que indicar el cliente.',
                'cliente_id',
            );
        }
    }

    private function moverGarrafones(Venta $venta, ?Cliente $cliente, User $usuario): void
    {
        $diferencia = $venta->envasesPrestados();

        if ($diferencia === 0 || ! $cliente) {
            return;
        }

        $anterior = (int) $cliente->garrafones_prestados;
        $nuevo = $anterior + $diferencia;

        $cliente->update(['garrafones_prestados' => $nuevo]);

        MovimientoGarrafon::create([
            'empresa_id' => $venta->empresa_id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => $venta->fecha_hora,
            'tipo' => $diferencia > 0
                ? MovimientoGarrafon::TIPO_PRESTAMO
                : MovimientoGarrafon::TIPO_DEVOLUCION,
            'cantidad' => $diferencia,
            'saldo_anterior' => $anterior,
            'saldo_nuevo' => $nuevo,
            'venta_id' => $venta->id,
            'jornada_ruta_id' => $venta->jornada_ruta_id,
            'concepto' => "Venta {$venta->numero}",
            'registrado_por' => $usuario->id,
        ]);
    }

    private function cerrarPedido(DatosVenta $datos, Venta $venta): void
    {
        if (! $datos->pedidoId) {
            return;
        }

        $pedido = Pedido::find($datos->pedidoId);

        if (! $pedido) {
            throw new ReglaDeNegocio('El pedido no existe en esta purificadora.', 'pedido_id');
        }

        if ($pedido->estado === Pedido::ESTADO_ENTREGADO) {
            throw new ReglaDeNegocio('Ese pedido ya fue entregado.', 'pedido_id');
        }

        $pedido->update(['estado' => Pedido::ESTADO_ENTREGADO]);

        unset($venta);
    }
}
