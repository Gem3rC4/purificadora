<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Ruta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Ruta>
 */
class RutaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'nombre' => 'Ruta '.fake()->unique()->numberBetween(1, 99),
            'activo' => true,
        ];
    }
}
