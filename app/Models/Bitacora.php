<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una línea de la bitácora: quién tocó qué y cuándo. */
class Bitacora extends Model
{
    use PerteneceAEmpresa;

    public const ACCION_CREO = 'creo';

    public const ACCION_CAMBIO = 'cambio';

    public const ACCION_ELIMINO = 'elimino';

    protected $table = 'bitacora';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
            'cambios' => 'array',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
