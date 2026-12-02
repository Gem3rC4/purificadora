<?php

namespace App\Models;

use App\Models\Concerns\PerteneceAEmpresa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Cuenta corriente del cliente. Es la fuente de verdad del saldo;
 * clientes.saldo_credito solo guarda el último valor para consultarlo rápido.
 */
class MovimientoCredito extends Model
{
    use PerteneceAEmpresa;

    public const TIPO_CARGO = 'cargo';

    public const TIPO_ABONO = 'abono';

    public const TIPO_AJUSTE = 'ajuste';

    protected $table = 'movimientos_credito';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'fecha_hora' => 'datetime',
            'fecha_vencimiento' => 'date',
            'monto' => 'decimal:2',
            'saldo_anterior' => 'decimal:2',
            'saldo_nuevo' => 'decimal:2',
            'saldo_pendiente' => 'decimal:2',
        ];
    }

    public function cliente(): BelongsTo
    {
        return $this->belongsTo(Cliente::class);
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class);
    }

    public function cobro(): BelongsTo
    {
        return $this->belongsTo(Cobro::class);
    }

    public function estaVencido(): bool
    {
        return $this->tipo === self::TIPO_CARGO
            && (float) $this->saldo_pendiente > 0
            && $this->fecha_vencimiento?->isPast();
    }
}
