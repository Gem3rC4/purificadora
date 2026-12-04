<?php

namespace App\Services\Caja;

use App\Exceptions\ReglaDeNegocio;
use App\Models\CorteCaja;

/**
 * No dejar entrar dinero a un día cuya caja ya se cerró.
 *
 * Un corte se cuenta, se firma y se archiva. Si después se le pudiera
 * meter una venta o un gasto, la hoja firmada dejaría de coincidir con
 * el sistema, y entonces no sirve de nada tenerla.
 */
class ExigirCajaAbierta
{
    public function __invoke(?string $fecha, ?string $campo = null): void
    {
        if (blank($fecha)) {
            return;
        }

        $cerrada = CorteCaja::where('fecha', $fecha)
            ->where('estado', CorteCaja::ESTADO_CERRADA)
            ->exists();

        if (! $cerrada) {
            return;
        }

        throw new ReglaDeNegocio(
            'La caja de ese día ya está cerrada. Pida al administrador que la reabra.',
            $campo,
        );
    }
}
