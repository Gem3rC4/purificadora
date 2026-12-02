<?php

namespace Database\Factories;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Pedido;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pedido>
 */
class PedidoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'empresa_id' => Empresa::factory(),
            'cliente_id' => Cliente::factory(),
            'fecha_pedido' => now(),
            'fecha_entrega' => today(),
            'origen' => 'whatsapp',
            'estado' => Pedido::ESTADO_PENDIENTE,
            'forma_pago_prevista' => 'contado',
        ];
    }

    public function paraEmpresa(Empresa $empresa): static
    {
        return $this->state(fn () => [
            'empresa_id' => $empresa->id,
            'cliente_id' => Cliente::factory()->create(['empresa_id' => $empresa->id]),
        ]);
    }
}
