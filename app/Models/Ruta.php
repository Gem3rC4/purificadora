<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Ruta extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    protected $table = 'rutas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'repartidor_id');
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    public function jornadas(): HasMany
    {
        return $this->hasMany(JornadaRuta::class);
    }

    /** La jornada de hoy, si el camión ya salió. */
    public function jornadaDeHoy(): ?JornadaRuta
    {
        return $this->jornadas()->whereDate('fecha', today())->first();
    }
}
