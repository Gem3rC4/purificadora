<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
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

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class);
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class);
    }
}
