<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Cobro extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    protected $table = 'cobros';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
            'sincronizado_at' => 'datetime',
            'monto' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $cobro) {
            $cobro->uuid ??= (string) Str::uuid();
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

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(AplicacionCobro::class);
    }
}
