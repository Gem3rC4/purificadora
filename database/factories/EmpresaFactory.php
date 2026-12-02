<?php

namespace Database\Factories;

use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Empresa>
 */
class EmpresaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Purificadora '.fake()->unique()->company(),
            'telefono' => fake()->numerify('####-####'),
            'municipio' => fake()->randomElement(['Cuilapa', 'Barberena', 'Chiquimulilla']),
            'departamento' => 'Santa Rosa',
            'activo' => true,
        ];
    }

    public function inactiva(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
