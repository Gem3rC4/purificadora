<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Billete por billete de lo que había en la gaveta al cerrar. */
class ConteoCaja extends Model
{
    protected $table = 'conteos_caja';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['denominacion' => 'decimal:2', 'subtotal' => 'decimal:2'];
    }

    public function corte(): BelongsTo
    {
        return $this->belongsTo(CorteCaja::class, 'corte_caja_id');
    }
}
