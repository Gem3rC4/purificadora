<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['empresa_id', 'name', 'email', 'password', 'rol', 'telefono', 'activo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable, SoftDeletes;

    /** Ve y configura todas las purificadoras. Es el dueño del SaaS. */
    public const ROL_SUPERADMIN = 'superadmin';

    /** Dueño de la purificadora: ve todo lo de su empresa. */
    public const ROL_ADMIN = 'admin';

    /** Mostrador y oficina: ventas, pedidos, cobros, carga de camiones. */
    public const ROL_OPERADOR = 'operador';

    /** Solo su ruta del día, desde el celular. */
    public const ROL_REPARTIDOR = 'repartidor';

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'ultimo_acceso_at' => 'datetime',
            'password' => 'hashed',
            'activo' => 'boolean',
        ];
    }

    public function empresa(): BelongsTo
    {
        return $this->belongsTo(Empresa::class);
    }

    public function empleado(): HasOne
    {
        return $this->hasOne(Empleado::class);
    }

    public function esSuperadmin(): bool
    {
        return $this->rol === self::ROL_SUPERADMIN;
    }

    public function esAdmin(): bool
    {
        return in_array($this->rol, [self::ROL_SUPERADMIN, self::ROL_ADMIN], true);
    }

    public function esRepartidor(): bool
    {
        return $this->rol === self::ROL_REPARTIDOR;
    }
}
