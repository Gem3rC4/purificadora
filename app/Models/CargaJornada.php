<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CargaJornada extends Model
{
    protected $table = 'carga_jornada';

    protected $guarded = ['id'];

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(JornadaRuta::class, 'jornada_ruta_id');
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class);
    }

    /** Lo que debería quedar en el camión según lo cargado y lo vendido. */
    public function cantidadEsperada(): int
    {
        return $this->cantidad_cargada + $this->cantidad_recargada - $this->cantidad_vendida;
    }
}
