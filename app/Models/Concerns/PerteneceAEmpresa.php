<?php

namespace App\Models\Concerns;

use App\Models\Empresa;
use App\Models\Scopes\EmpresaScope;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Todo registro del sistema pertenece a una purificadora. Este trait aplica
 * el filtro global por empresa y rellena empresa_id al crear, para que ningún
 * consulta ni inserción se escape del inquilino activo.
 */
#[ScopedBy(EmpresaScope::class)]
trait PerteneceAEmpresa
{
    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public static function bootPerteneceAEmpresa(): void
    {
        static::creating(function ($model) {
            if (empty($model->empresa_id) && ($empresaId = EmpresaScope::empresaId())) {
                $model->empresa_id = $empresaId;
            }
        });
    }
}
