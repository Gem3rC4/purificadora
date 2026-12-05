<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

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

    public function horario(): HasMany
    {
        return $this->hasMany(HorarioEmpleado::class)->orderBy('dia');
    }

    public function asistencias(): HasMany
    {
        return $this->hasMany(Asistencia::class);
    }

    /**
     * Los días de la semana que trabaja, por número (1 lunes, 7 domingo).
     *
     * Si no se le ha puesto horario se asume de lunes a sábado, que es
     * lo corriente: sin esto, al que nunca se le llenó la ficha le
     * saldrían faltas en domingo.
     *
     * @return list<int>
     */
    public function diasQueTrabaja(): array
    {
        $horario = $this->relationLoaded('horario') ? $this->horario : $this->horario()->get();

        if ($horario->isEmpty()) {
            return [1, 2, 3, 4, 5, 6];
        }

        return $horario->where('trabaja', true)->pluck('dia')->map(fn ($dia) => (int) $dia)->values()->all();
    }

    /** Si ese día de la semana le toca trabajar. */
    public function leTocaTrabajar(Carbon $dia): bool
    {
        return in_array($dia->dayOfWeekIso, $this->diasQueTrabaja(), true);
    }

    public function scopeRepartidores($query)
    {
        return $query->where('puesto', self::PUESTO_REPARTIDOR)->where('activo', true);
    }
}
