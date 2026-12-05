<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Las horas que alguien se quedó de más un día. */
class HoraExtra extends Model
{
    use HasFactory, PerteneceAEmpresa;

    /**
     * La jornada ordinaria de ley.
     *
     * La hora se saca sobre ocho y no sobre lo que diga el horario del
     * día, para que la hora del sábado corto no salga más cara que la
     * del lunes.
     */
    public const HORAS_DE_JORNADA = 8;

    protected $table = 'horas_extra';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'horas' => 'decimal:2',
            'recargo' => 'decimal:2',
        ];
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por');
    }
}
