<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cobro>
 */
class CobroFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'cliente_id' => Cliente::factory(),
            'fecha_hora' => now(),
            'monto' => 100,
            'forma_pago' => 'efectivo',
            'estado' => 'activo',
        ];
    }
}
