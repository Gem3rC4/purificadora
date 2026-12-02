<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Pedido extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_ASIGNADO = 'asignado';

    public const ESTADO_ENTREGADO = 'entregado';

    public const ESTADO_CANCELADO = 'cancelado';

    protected $table = 'pedidos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha_pedido' => 'datetime',
            'fecha_entrega' => 'date',
            'total_estimado' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $pedido) {
            $pedido->uuid ??= (string) Str::uuid();
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function ruta(): BelongsTo
    {
        return $this->belongsTo(Ruta::class);
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(JornadaRuta::class, 'jornada_ruta_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PedidoItem::class);
    }

    public function scopePendientes($query)
    {
        return $query->whereIn('estado', [self::ESTADO_PENDIENTE, self::ESTADO_ASIGNADO]);
    }
}
