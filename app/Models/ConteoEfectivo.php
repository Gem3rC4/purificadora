<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConteoEfectivo extends Model
{
    protected $table = 'conteos_efectivo';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['denominacion' => 'decimal:2', 'subtotal' => 'decimal:2'];
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(JornadaRuta::class, 'jornada_ruta_id');
    }
}
