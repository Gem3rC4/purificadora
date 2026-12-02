<?php

namespace Database\Factories;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Ruta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JornadaRuta>
 */
class JornadaRutaFactory extends Factory
{
    /**
     * Ruta y repartidor se crean en la misma empresa que la jornada: una
     * jornada con piezas de otra purificadora no existe en la realidad.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $empresa = Empresa::factory()->create();

        return $this->atributosPara($empresa);
    }

    public function paraEmpresa(Empresa $empresa): static
    {
        return $this->state(fn () => $this->atributosPara($empresa));
    }

    public function cerrada(): static
    {
        return $this->state(fn () => [
            'estado' => JornadaRuta::ESTADO_CERRADA,
            'cerrada_at' => now(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function atributosPara(Empresa $empresa): array
    {
        return [
            'empresa_id' => $empresa->id,
            'ruta_id' => Ruta::factory()->create(['empresa_id' => $empresa->id])->id,
            'repartidor_id' => Empleado::factory()->create(['empresa_id' => $empresa->id])->id,
            'fecha' => today(),
            'hora_salida' => now()->setTime(7, 10),
            'estado' => JornadaRuta::ESTADO_EN_RUTA,
        ];
    }
}
