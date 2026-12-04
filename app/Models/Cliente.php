<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Cliente extends Model
{
    use HasFactory, PerteneceAEmpresa, SoftDeletes;

    protected $table = 'clientes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'limite_credito' => 'decimal:2',
            'saldo_credito' => 'decimal:2',
            'deposito_en_garantia' => 'decimal:2',
            'latitud' => 'decimal:7',
            'longitud' => 'decimal:7',
            'permite_credito' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    public function ruta(): BelongsTo
    {
        return $this->belongsTo(Ruta::class);
    }

    public function precios(): HasMany
    {
        return $this->hasMany(PrecioCliente::class);
    }

    public function ventas(): HasMany
    {
        return $this->hasMany(Venta::class);
    }

    public function pedidos(): HasMany
    {
        return $this->hasMany(Pedido::class);
    }

    public function cobros(): HasMany
    {
        return $this->hasMany(Cobro::class);
    }

    public function movimientosCredito(): HasMany
    {
        return $this->hasMany(MovimientoCredito::class);
    }

    public function movimientosGarrafon(): HasMany
    {
        return $this->hasMany(MovimientoGarrafon::class);
    }

    /** Cargos con saldo pendiente cuya fecha de pago ya pasó. */
    public function cargosVencidos(): HasMany
    {
        return $this->movimientosCredito()
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->where('saldo_pendiente', '>', 0)
            ->whereDate('fecha_vencimiento', '<', today());
    }

    /**
     * Un límite en cero es «no se le fía», no «se le fía sin tope». Lo
     * contrario sería abrirle la caja a quien el dueño creyó dejar en cero.
     */
    public function tieneLimiteDeCreditoDefinido(): bool
    {
        return (float) $this->limite_credito > 0;
    }

    /** Deuda viva del cliente; lo que pagó de más no cuenta como deuda. */
    public function deuda(): float
    {
        return max((float) $this->saldo_credito, 0);
    }

    public function tieneCreditoDisponible(float $monto): bool
    {
        if (! $this->permite_credito || ! $this->tieneLimiteDeCreditoDefinido()) {
            return false;
        }

        // Se mide contra la deuda, no contra el saldo: un abono de más deja
        // saldo a favor, y eso no debe subirle el techo de crédito.
        return ($this->deuda() + $monto) <= (float) $this->limite_credito;
    }

    /** Cuánto más se le puede fiar hoy. */
    public function creditoDisponible(): float
    {
        if (! $this->permite_credito) {
            return 0.0;
        }

        return round(max(0, (float) $this->limite_credito - $this->deuda()), 2);
    }

    public function scopeActivos($query)
    {
        return $query->where('activo', true);
    }
}
