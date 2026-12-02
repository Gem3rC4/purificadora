<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Gasto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Gasto>
 */
class GastoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'fecha' => today(),
            'descripcion' => fake()->words(3, true),
            'monto' => 100,
            'con_comprobante' => false,
            'forma_pago' => 'efectivo',
        ];
    }
}
