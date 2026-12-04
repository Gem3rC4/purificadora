<?php

namespace Database\Factories;

use App\Models\CorteCaja;
use App\Models\Empresa;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CorteCaja>
 */
class CorteCajaFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'fecha' => today(),
            'estado' => CorteCaja::ESTADO_ABIERTA,
        ];
    }

    public function cerrada(): static
    {
        return $this->state(fn () => [
            'estado' => CorteCaja::ESTADO_CERRADA,
            'cerrada_at' => now(),
        ]);
    }
}
