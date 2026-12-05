<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Gasto extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    protected $table = 'gastos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha' => 'date',
            'monto' => 'decimal:2',
            'con_comprobante' => 'boolean',
            'pagado_de_caja' => 'boolean',
            'al_credito' => 'boolean',
            'fecha_vencimiento' => 'date',
            'fecha_pago' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $gasto) {
            $gasto->uuid ??= (string) Str::uuid();
        });
    }

    public function categoria(): BelongsTo
    {
        return $this->belongsTo(CategoriaGasto::class, 'categoria_gasto_id');
    }

    public function jornada(): BelongsTo
    {
        return $this->belongsTo(JornadaRuta::class, 'jornada_ruta_id');
    }

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class);
    }

    public function abonos(): HasMany
    {
        return $this->hasMany(AbonoGasto::class)->orderBy('fecha')->orderBy('id');
    }

    /** Lo que se quedó debiendo y todavía no se ha saldado. */
    public function estaPorPagar(): bool
    {
        return $this->al_credito && $this->fecha_pago === null;
    }

    /** Lo que ya se le abonó a esta cuenta. */
    public function abonado(): float
    {
        return round((float) $this->abonos()->sum('monto'), 2);
    }

    /** Lo que todavía se debe de esta cuenta. */
    public function saldo(): float
    {
        if (! $this->al_credito) {
            return 0.0;
        }

        return round(max((float) $this->monto - $this->abonado(), 0), 2);
    }

    public function estaVencido(): bool
    {
        return $this->estaPorPagar()
            && $this->fecha_vencimiento !== null
            && $this->fecha_vencimiento->lessThan(today());
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }
}
