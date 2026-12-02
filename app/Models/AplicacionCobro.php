<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AplicacionCobro extends Model
{
    protected $table = 'aplicaciones_cobro';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['monto_aplicado' => 'decimal:2'];
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class);
    }

    public function cargo(): BelongsTo
    {
        return $this->belongsTo(MovimientoCredito::class, 'movimiento_cargo_id');
    }
}
