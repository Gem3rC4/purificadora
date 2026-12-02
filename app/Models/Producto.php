<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Producto extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    public const TIPO_GARRAFON = 'garrafon';

    public const TIPO_BOTELLA = 'botella';

    public const TIPO_BOLSA = 'bolsa';

    public const TIPO_INSUMO = 'insumo';

    protected $table = 'productos';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'precio_base' => 'decimal:2',
            'costo' => 'decimal:2',
            'existencia' => 'decimal:2',
            'existencia_minima' => 'decimal:2',
            'retornable' => 'boolean',
            'vendible' => 'boolean',
            'controla_existencia' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function preciosCliente(): HasMany
    {
        return $this->hasMany(PrecioCliente::class);
    }

    public function movimientosInventario(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class);
    }

    /** Precio pactado con el cliente, o el de lista si no tiene uno. */
    public function precioPara(?Cliente $cliente): float
    {
        if (! $cliente) {
            return (float) $this->precio_base;
        }

        $especial = $this->preciosCliente()
            ->where('cliente_id', $cliente->id)
            ->value('precio');

        return (float) ($especial ?? $this->precio_base);
    }

    public function scopeVendibles($query)
    {
        return $query->where('vendible', true)->where('activo', true);
    }
}
