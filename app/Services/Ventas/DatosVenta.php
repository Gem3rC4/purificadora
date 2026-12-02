<?php

namespace App\Services\Ventas;

use Illuminate\Support\Carbon;

/**
 * Lo que hace falta para registrar una venta, ya validado por el
 * FormRequest. Existe para que el servicio no reciba un array suelto.
 */
class DatosVenta
{
    /**
     * @param  list<array{producto_id: int, cantidad: int, precio_cobrado?: float|null}>  $items
     */
    public function __construct(
        public readonly array $items,
        public readonly string $canal,
        public readonly string $formaPago,
        public readonly ?int $clienteId = null,
        public readonly ?int $jornadaRutaId = null,
        public readonly ?int $pedidoId = null,
        public readonly ?string $uuid = null,
        public readonly ?Carbon $fechaHora = null,
        public readonly float $montoContado = 0,
        public readonly float $descuento = 0,
        public readonly int $envasesEntregados = 0,
        public readonly int $envasesRecibidos = 0,
        public readonly ?string $notas = null,
        public readonly ?Carbon $creadaEnDispositivoAt = null,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public static function desdeArray(array $datos): self
    {
        return new self(
            items: $datos['items'],
            canal: $datos['canal'],
            formaPago: $datos['forma_pago'],
            clienteId: $datos['cliente_id'] ?? null,
            jornadaRutaId: $datos['jornada_ruta_id'] ?? null,
            pedidoId: $datos['pedido_id'] ?? null,
            uuid: $datos['uuid'] ?? null,
            fechaHora: isset($datos['fecha_hora']) ? Carbon::parse($datos['fecha_hora']) : null,
            montoContado: (float) ($datos['monto_contado'] ?? 0),
            descuento: (float) ($datos['descuento'] ?? 0),
            envasesEntregados: (int) ($datos['envases_entregados'] ?? 0),
            envasesRecibidos: (int) ($datos['envases_recibidos'] ?? 0),
            notas: $datos['notas'] ?? null,
            creadaEnDispositivoAt: isset($datos['creada_en_dispositivo_at'])
                ? Carbon::parse($datos['creada_en_dispositivo_at'])
                : null,
        );
    }
}
