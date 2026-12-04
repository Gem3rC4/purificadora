<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** Una parada de la ruta: a quién se le pasó y qué pasó ahí. */
class VisitaRuta extends Model
{
    use HasFactory, PerteneceAEmpresa;

    /** Se le pasó, haya comprado o no. */
    public const RESULTADO_VISITADO = 'visitado';

    public const RESULTADO_NO_ESTABA = 'no_estaba';

    public const RESULTADO_NO_QUISO = 'no_quiso';

    public const RESULTADO_OTRO = 'otro';

    /** @var list<string> */
    public const RESULTADOS = [
        self::RESULTADO_VISITADO,
        self::RESULTADO_NO_ESTABA,
        self::RESULTADO_NO_QUISO,
        self::RESULTADO_OTRO,
    ];

    protected $table = 'visitas_ruta';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'hora' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $visita) {
            $visita->uuid ??= (string) Str::uuid();
        });
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(JornadaRuta::class, 'jornada_ruta_id');
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    /** Las que cuentan como «ya no hay que volver». */
    public function seAtendio(): bool
    {
        return $this->resultado === self::RESULTADO_VISITADO;
    }
}
