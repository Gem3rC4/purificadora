<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CategoriaGasto extends Model
{
    use HasFactory, PerteneceAEmpresa;

    protected $table = 'categorias_gasto';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['es_de_ruta' => 'boolean', 'activo' => 'boolean'];
    }

    public function gastos(): HasMany
    {
        return $this->hasMany(Gasto::class);
    }
}
