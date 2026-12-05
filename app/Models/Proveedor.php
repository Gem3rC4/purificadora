<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** A quién se le compra: tapones, etiquetas, garrafones, el camión. */
class Proveedor extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    protected $table = 'proveedores';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(Gasto::class);
    }

    /**
     * Lo que se le debe hoy: el monto de cada compra al crédito menos
     * lo que ya se le haya abonado.
     */
    public function saldo(): float
    {
        return round($this->gastos()
            ->where('al_credito', true)
            ->whereNull('fecha_pago')
            ->with('abonos')
            ->get()
            ->sum(fn (Gasto $gasto) => $gasto->saldo()), 2);
    }
}
