<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Empresa extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'empresas';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function usuarios(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function clientes(): HasMany
    {
        return $this->hasMany(Cliente::class);
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class);
    }

    public function rutas(): HasMany
    {
        return $this->hasMany(Ruta::class);
    }

    public function configuraciones(): HasMany
    {
        return $this->hasMany(Configuracion::class);
    }

    /** Lee un ajuste libre de la empresa. */
    public function config(string $clave, mixed $default = null): mixed
    {
        return $this->configuraciones()->where('clave', $clave)->value('valor') ?? $default;
    }

    /** Guarda un ajuste libre. Con null se borra, y vuelve el valor de siempre. */
    public function guardarConfig(string $clave, mixed $valor): void
    {
        if ($valor === null || $valor === '') {
            $this->configuraciones()->where('clave', $clave)->delete();

            return;
        }

        Configuracion::updateOrCreate(
            ['empresa_id' => $this->id, 'clave' => $clave],
            ['valor' => (string) $valor],
        );
    }
}
