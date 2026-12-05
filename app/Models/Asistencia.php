<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Si el empleado vino a trabajar ese día, y si se le paga. */
class Asistencia extends Model
{
    use HasFactory, PerteneceAEmpresa;

    public const PRESENTE = 'presente';

    public const FALTA = 'falta';

    public const PERMISO = 'permiso';

    public const VACACIONES = 'vacaciones';

    /** Suspendido por el IGSS: lo paga el seguro, no la purificadora. */
    public const SUSPENSION = 'suspension';

    public const ESTADOS = [
        self::PRESENTE,
        self::FALTA,
        self::PERMISO,
        self::VACACIONES,
        self::SUSPENSION,
    ];

    /**
     * Si no dicen otra cosa, qué se le paga de cada estado.
     *
     * La falta no se paga y las vacaciones sí; el permiso y la
     * suspensión se dejan en lo más común, pero el dueño los puede
     * cambiar caso por caso: hay permisos con goce de sueldo.
     */
    public const SE_PAGA_POR_OMISION = [
        self::PRESENTE => true,
        self::FALTA => false,
        self::PERMISO => false,
        self::VACACIONES => true,
        self::SUSPENSION => false,
    ];

    public const COMO_SE_DICE = [
        self::PRESENTE => 'Vino',
        self::FALTA => 'Faltó',
        self::PERMISO => 'Permiso',
        self::VACACIONES => 'Vacaciones',
        self::SUSPENSION => 'Suspensión del IGSS',
    ];

    protected $table = 'asistencias';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'se_paga' => 'boolean',
            'justificada' => 'boolean',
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
