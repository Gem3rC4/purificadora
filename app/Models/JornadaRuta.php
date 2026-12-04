<?php

namespace App\Models;

use App\Exceptions\ReglaDeNegocio;
use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Salida de un camión en una ruta un día. Concentra el cuadre de caja.
 */
class JornadaRuta extends Model
{
    use HasFactory, PerteneceAEmpresa;

    public const ESTADO_CARGADA = 'cargada';

    public const ESTADO_EN_RUTA = 'en_ruta';

    public const ESTADO_EN_CUADRE = 'en_cuadre';

    public const ESTADO_CERRADA = 'cerrada';

    public const ESTADO_ANULADA = 'anulada';

    public const RESOLUCION_DESCUENTO = 'descontado_repartidor';

    public const RESOLUCION_PERDIDA = 'perdida_justificada';

    protected $table = 'jornadas_ruta';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'hora_salida' => 'datetime',
            'hora_regreso' => 'datetime',
            'cerrada_at' => 'datetime',
            'monto_ventas_contado' => 'decimal:2',
            'monto_ventas_credito' => 'decimal:2',
            'monto_cobros' => 'decimal:2',
            'monto_gastos' => 'decimal:2',
            'monto_depositos' => 'decimal:2',
            'monto_debe_entregar' => 'decimal:2',
            'monto_entregado' => 'decimal:2',
            'faltante' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $jornada) {
            $jornada->uuid ??= (string) Str::uuid();
        });
    }

    public function ruta(): BelongsTo
    {
        return $this->belongsTo(Ruta::class);
    }

    public function repartidor(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'repartidor_id');
    }

    public function ayudante(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'ayudante_id');
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }

    public function carga(): HasMany
    {
        return $this->hasMany(CargaJornada::class);
    }

    public function conteoEfectivo(): HasMany
    {
        return $this->hasMany(ConteoEfectivo::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(Gasto::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    /** Las paradas del día: a quién se le pasó y qué pasó ahí. */
    public function visitas(): HasMany
    {
        return $this->hasMany(VisitaRuta::class);
    }

    public function estaCerrada(): bool
    {
        return $this->estado === self::ESTADO_CERRADA;
    }

    public function cuadra(): bool
    {
        return abs((float) $this->faltante) < 0.01;
    }

    /**
     * Oficina puede tocar cualquier ruta; un repartidor solo aquella en la
     * que va, sea como responsable o como ayudante.
     */
    public function puedeOperarla(User $usuario): bool
    {
        if (! $usuario->esRepartidor()) {
            return true;
        }

        // Se busca sin el filtro global y acotando a la empresa de la
        // jornada: así la comprobación no depende de que la sesión ya esté
        // resuelta, que es de lo que justamente protege.
        $empleadoId = Empleado::withoutGlobalScopes()
            ->where('user_id', $usuario->id)
            ->where('empresa_id', $this->empresa_id)
            ->value('id');

        return $empleadoId !== null
            && in_array((int) $empleadoId, [$this->repartidor_id, $this->ayudante_id], true);
    }

    /**
     * Sin esta barrera, un repartidor podría reescribir el conteo de
     * efectivo de otro y dejarle un faltante que no es suyo.
     *
     * @throws ReglaDeNegocio
     */
    public function exigirQuePuedaOperarla(User $usuario): void
    {
        if (! $this->puedeOperarla($usuario)) {
            throw new ReglaDeNegocio(
                'Esta ruta no es suya. Solo puede trabajar sobre la ruta que le asignaron.',
                'jornada_ruta_id',
            );
        }
    }
}
