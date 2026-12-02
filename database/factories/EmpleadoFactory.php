<?php

namespace Database\Factories;

use App\Models\Empleado;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Empleado>
 */
class EmpleadoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'nombre' => fake()->name(),
            'puesto' => Empleado::PUESTO_REPARTIDOR,
            'telefono' => fake()->numerify('####-####'),
            'salario_base' => 3000,
            'comision_por_garrafon' => 0.50,
            'fecha_ingreso' => now()->subYear(),
            'activo' => true,
        ];
    }
}
