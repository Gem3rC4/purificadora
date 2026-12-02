<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VentaItem extends Model
{
    protected $table = 'venta_items';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'precio_unitario' => 'decimal:2',
            'costo_unitario' => 'decimal:2',
            'descuento' => 'decimal:2',
            'importe' => 'decimal:2',
        ];
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }
}
