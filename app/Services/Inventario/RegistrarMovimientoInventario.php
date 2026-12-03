<?php

namespace App\Services\Inventario;

use App\Exceptions\ReglaDeNegocio;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Lo que entra y sale de la bodega por fuera de las ventas.
 *
 * Sin esto la existencia solo bajaba —con cada venta y cada carga de
 * camión— y en una semana la bodega quedaba en negativo, con la alerta
 * de «queda poco» encendida para siempre.
 */
class RegistrarMovimientoInventario
{
    /** Lo que suma a la bodega y lo que resta. */
    private const SUMAN = [
        MovimientoInventario::TIPO_PRODUCCION,
        MovimientoInventario::TIPO_COMPRA,
    ];

    private const RESTAN = [
        MovimientoInventario::TIPO_MERMA,
    ];

    /**
     * @param  array<string, mixed>  $datos
     */
    public function __invoke(array $datos, User $usuario): MovimientoInventario
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $producto = Producto::lockForUpdate()->find($datos['producto_id']);

            if (! $producto) {
                throw new ReglaDeNegocio('El producto no existe en esta purificadora.', 'producto_id');
            }

            if (! $producto->controla_existencia) {
                throw new ReglaDeNegocio(
                    "«{$producto->nombre}» no lleva control de existencia.",
                    'producto_id',
                );
            }

            $cantidad = $this->conSigno($datos['tipo'], (float) $datos['cantidad']);

            $anterior = (float) $producto->existencia;
            $nueva = round($anterior + $cantidad, 2);

            if ($nueva < 0) {
                throw new ReglaDeNegocio(sprintf(
                    'En bodega hay %s de «%s»: no se pueden descontar %s.',
                    rtrim(rtrim(number_format($anterior, 2), '0'), '.'),
                    $producto->nombre,
                    rtrim(rtrim(number_format(abs($cantidad), 2), '0'), '.'),
                ), 'cantidad');
            }

            $producto->update(['existencia' => $nueva]);

            return MovimientoInventario::create([
                'empresa_id' => $usuario->empresa_id,
                'producto_id' => $producto->id,
                'fecha_hora' => isset($datos['fecha_hora'])
                    ? Carbon::parse($datos['fecha_hora'])
                    : now(),
                'tipo' => $datos['tipo'],
                'cantidad' => $cantidad,
                'existencia_anterior' => $anterior,
                'existencia_nueva' => $nueva,
                'costo_unitario' => $datos['costo_unitario'] ?? 0,
                'concepto' => $datos['concepto'] ?? $this->conceptoPorDefecto($datos['tipo']),
                'registrado_por' => $usuario->id,
            ])->load('producto');
        });
    }

    private function conSigno(string $tipo, float $cantidad): float
    {
        if (in_array($tipo, self::SUMAN, true)) {
            return abs($cantidad);
        }

        if (in_array($tipo, self::RESTAN, true)) {
            return -abs($cantidad);
        }

        if ($tipo === MovimientoInventario::TIPO_AJUSTE) {
            // El ajuste lleva el signo que le pongan: corrige en los dos
            // sentidos, que para eso existe.
            return $cantidad;
        }

        throw new ReglaDeNegocio('Ese tipo de movimiento no existe.', 'tipo');
    }

    private function conceptoPorDefecto(string $tipo): string
    {
        return match ($tipo) {
            MovimientoInventario::TIPO_PRODUCCION => 'Producción del día',
            MovimientoInventario::TIPO_COMPRA => 'Compra a proveedor',
            MovimientoInventario::TIPO_MERMA => 'Merma',
            default => 'Ajuste de existencia',
        };
    }
}
