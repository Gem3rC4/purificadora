<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Qué días trabaja un empleado y de qué hora a qué hora.
 *
 * Un renglón por día de la semana: el sábado es medio día y hay quien
 * descansa el miércoles y trabaja el domingo.
 */
class HorarioEmpleado extends Model
{
    use HasFactory, PerteneceAEmpresa;

    /** 1 es lunes y 7 domingo. */
    public const DIAS = [
        1 => 'Lunes',
        2 => 'Martes',
        3 => 'Miércoles',
        4 => 'Jueves',
        5 => 'Viernes',
        6 => 'Sábado',
        7 => 'Domingo',
    ];

    protected $table = 'horarios_empleado';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['trabaja' => 'boolean'];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    /** «07:00 a 17:00», o «Descansa». */
    public function enPalabras(): string
    {
        if (! $this->trabaja) {
            return 'Descansa';
        }

        if (! $this->hora_entrada || ! $this->hora_salida) {
            return 'Trabaja';
        }

        return substr((string) $this->hora_entrada, 0, 5).' a '.substr((string) $this->hora_salida, 0, 5);
    }
}
