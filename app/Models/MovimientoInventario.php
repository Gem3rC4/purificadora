<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kardex de existencias en planta. */
class MovimientoInventario extends Model
{
    use PerteneceAEmpresa;

    public const TIPO_PRODUCCION = 'produccion';

    public const TIPO_COMPRA = 'compra';

    public const TIPO_SALIDA_RUTA = 'salida_ruta';

    public const TIPO_RETORNO_RUTA = 'retorno_ruta';

    public const TIPO_VENTA_PLANTA = 'venta_planta';

    public const TIPO_MERMA = 'merma';

    public const TIPO_AJUSTE = 'ajuste';

    protected $table = 'movimientos_inventario';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
            'cantidad' => 'decimal:2',
            'existencia_anterior' => 'decimal:2',
            'existencia_nueva' => 'decimal:2',
            'costo_unitario' => 'decimal:2',
        ];
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(JornadaRuta::class, 'jornada_ruta_id');
    }
}
