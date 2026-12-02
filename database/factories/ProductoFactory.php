<?php

namespace Database\Factories;

use App\Models\Empresa;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'nombre' => fake()->words(2, true),
            'tipo' => Producto::TIPO_GARRAFON,
            'precio_base' => 15.00,
            'costo' => 4.50,
            'retornable' => true,
            'vendible' => true,
            'activo' => true,
        ];
    }

    public function garrafon(): static
    {
        return $this->state(fn () => [
            'nombre' => 'Garrafón 5 galones',
            'tipo' => Producto::TIPO_GARRAFON,
            'precio_base' => 15.00,
            'retornable' => true,
        ]);
    }

    public function insumo(): static
    {
        return $this->state(fn () => [
            'tipo' => Producto::TIPO_INSUMO,
            'vendible' => false,
            'retornable' => false,
        ]);
    }
}
