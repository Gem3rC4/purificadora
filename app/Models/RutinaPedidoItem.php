<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una línea de la rutina: qué producto y cuánto. */
class RutinaPedidoItem extends Model
{
    protected $table = 'rutinas_pedido_items';

    protected $guarded = ['id'];

    public function rutina(): BelongsTo
    {
        return $this->belongsTo(RutinaPedido::class, 'rutina_pedido_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
