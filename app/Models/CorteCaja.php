<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * El cuadre de la caja del mostrador de un día.
 */
class CorteCaja extends Model
{
    use HasFactory, PerteneceAEmpresa;

    public const ESTADO_ABIERTA = 'abierta';

    public const ESTADO_CERRADA = 'cerrada';

    public const RESOLUCION_DESCUENTO = 'descontado_empleado';

    public const RESOLUCION_PERDIDA = 'perdida_justificada';

    protected $table = 'cortes_caja';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'cerrada_at' => 'datetime',
            'fondo_inicial' => 'decimal:2',
            'monto_ventas_contado' => 'decimal:2',
            'monto_cobros' => 'decimal:2',
            'monto_depositos' => 'decimal:2',
            'monto_gastos' => 'decimal:2',
            'monto_debe_haber' => 'decimal:2',
            'monto_contado' => 'decimal:2',
            'faltante' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $corte) {
            $corte->uuid ??= (string) Str::uuid();
        });
    }

    public function conteo(): HasMany
    {
        return $this->hasMany(ConteoCaja::class);
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'responsable_id');
    }

    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrada_por');
    }

    public function estaCerrada(): bool
    {
        return $this->estado === self::ESTADO_CERRADA;
    }

    public function cuadra(): bool
    {
        return abs((float) $this->faltante) < 0.01;
    }
}
