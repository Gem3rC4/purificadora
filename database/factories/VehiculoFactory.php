<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Vehiculo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehiculo>
 */
class VehiculoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'nombre' => 'Camión '.fake()->unique()->numberBetween(1, 99),
            'placa' => fake()->bothify('P-###???'),
            'capacidad_garrafones' => 120,
            'activo' => true,
        ];
    }
}
