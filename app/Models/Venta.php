<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Venta extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    public const CANAL_PLANTA = 'planta';

    public const CANAL_RUTA = 'ruta';

    public const PAGO_CONTADO = 'contado';

    public const PAGO_CREDITO = 'credito';

    public const PAGO_MIXTO = 'mixto';

    public const ESTADO_ACTIVA = 'activa';

    public const ESTADO_ANULADA = 'anulada';

    protected $table = 'ventas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
            'creada_en_dispositivo_at' => 'datetime',
            'sincronizada_at' => 'datetime',
            'subtotal' => 'decimal:2',
            'descuento' => 'decimal:2',
            'total' => 'decimal:2',
            'monto_contado' => 'decimal:2',
            'monto_credito' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $venta) {
            $venta->uuid ??= (string) Str::uuid();
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(JornadaRuta::class, 'jornada_ruta_id');
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(VentaItem::class);
    }

    public function movimientosGarrafon(): HasMany
    {
        return $this->hasMany(MovimientoGarrafon::class);
    }

    /** Envases que el cliente se quedó debiendo en esta venta. */
    public function envasesPrestados(): int
    {
        return $this->envases_entregados - $this->envases_recibidos;
    }

    /**
     * Se califica la columna porque este scope se usa en reportes que
     * unen jornadas_ruta, que también tiene «estado».
     */
    public function scopeActivas($query)
    {
        return $query->where($query->getModel()->qualifyColumn('estado'), self::ESTADO_ACTIVA);
    }
}
