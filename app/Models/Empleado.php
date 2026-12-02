<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Empleado extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    public const PUESTO_REPARTIDOR = 'repartidor';

    protected $table = 'empleados';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha_ingreso' => 'date',
            'fecha_baja' => 'date',
            'salario_base' => 'decimal:2',
            'comision_por_garrafon' => 'decimal:2',
            'activo' => 'boolean',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function jornadas(): HasMany
    {
        return $this->hasMany(JornadaRuta::class, 'repartidor_id');
    }

    public function descuentos(): HasMany
    {
        return $this->hasMany(DescuentoEmpleado::class);
    }

    public function scopeRepartidores($query)
    {
        return $query->where('puesto', self::PUESTO_REPARTIDOR)->where('activo', true);
    }
}
