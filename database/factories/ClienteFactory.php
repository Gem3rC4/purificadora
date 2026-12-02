<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cliente>
 */
class ClienteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'nombre' => fake()->company(),
            'tipo' => fake()->randomElement(['casa', 'tienda', 'empresa', 'institucion']),
            'telefono' => fake()->numerify('####-####'),
            'direccion' => fake()->streetAddress(),
            'municipio' => 'Cuilapa',
            'activo' => true,
        ];
    }

    public function conCredito(float $limite = 1500, float $saldo = 0): static
    {
        return $this->state(fn () => [
            'permite_credito' => true,
            'limite_credito' => $limite,
            'saldo_credito' => $saldo,
            'dias_credito' => 15,
        ]);
    }

    public function conGarrafones(int $cantidad = 5): static
    {
        return $this->state(fn () => ['garrafones_prestados' => $cantidad]);
    }

    public function inactivo(): static
    {
        return $this->state(fn () => ['activo' => false]);
    }
}
