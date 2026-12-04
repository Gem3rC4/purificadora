<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Kardex de envases retornables en poder de cada cliente. */
class MovimientoGarrafon extends Model
{
    use PerteneceAEmpresa;

    public const TIPO_PRESTAMO = 'prestamo';

    public const TIPO_DEVOLUCION = 'devolucion';

    public const TIPO_PERDIDA = 'perdida';

    public const TIPO_COBRADO = 'cobrado';

    public const TIPO_AJUSTE = 'ajuste';

    protected $table = 'movimientos_garrafon';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
            'monto_cobrado' => 'decimal:2',
            'monto_deposito' => 'decimal:2',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(JornadaRuta::class, 'jornada_ruta_id');
    }
}
