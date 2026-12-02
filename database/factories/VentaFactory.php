<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Venta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Venta>
 */
class VentaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'fecha_hora' => now(),
            'canal' => Venta::CANAL_PLANTA,
            'forma_pago' => Venta::PAGO_CONTADO,
            'estado' => Venta::ESTADO_ACTIVA,
        ];
    }
}
