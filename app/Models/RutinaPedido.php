<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/** «Dos garrafones todos los martes», escrito una sola vez. */
class RutinaPedido extends Model
{
    use HasFactory, PerteneceAEmpresa;

    /** Lunes es 1 y domingo 7, como lo dice la gente. */
    public const DIAS = [1, 2, 3, 4, 5, 6, 7];

    protected $table = 'rutinas_pedido';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'dias' => 'array',
            'activo' => 'boolean',
            'generado_hasta' => 'date',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(RutinaPedidoItem::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    /** Si a este cliente le toca agua en esa fecha. */
    public function leTocaEl(Carbon $fecha): bool
    {
        return in_array($fecha->dayOfWeekIso, array_map('intval', $this->dias ?? []), true);
    }
}
