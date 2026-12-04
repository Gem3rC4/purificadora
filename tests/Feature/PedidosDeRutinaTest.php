<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\RutinaPedido;
use App\Models\User;
use App\Services\Pedidos\GenerarPedidosDeRutina;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * «A doña María dos garrafones todos los martes.»
 *
 * Lo que se prueba es que la rutina se escriba una sola vez y que el
 * pedido aparezca solo el día que toca, sin duplicarse por correr dos
 * veces ni pisar lo que alguien ya anotó a mano.
 */
class PedidosDeRutinaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Producto $garrafon;

    private Ruta $ruta;

    /** Un martes cualquiera, para que «los martes» signifique algo. */
    private Carbon $martes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $this->ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
        ]);

        $this->martes = Carbon::parse('2027-01-05')->startOfDay();
    }

    private function cliente(array $atributos = []): Cliente
    {
        return Cliente::factory()->create([
            'ruta_id' => $this->ruta->id,
            ...$atributos,
            'empresa_id' => $this->empresa->id,
        ]);
    }

    private function guardarRutina(Cliente $cliente, array $datos = []): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.clientes.rutina.guardar', $cliente), [
                'dias' => [2],
                'forma_pago_prevista' => 'contado',
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 2]],
                ...$datos,
            ])
            ->assertOk();
    }

    private function generar(?Carbon $fecha = null): int
    {
        return app(GenerarPedidosDeRutina::class)($fecha ?? $this->martes);
    }

    public function test_se_guarda_la_rutina_desde_la_ficha_del_cliente(): void
    {
        $cliente = $this->cliente();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.clientes.rutina.guardar', $cliente), [
                'dias' => [2, 5, 2],
                'forma_pago_prevista' => 'contado',
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 3]],
            ])
            ->assertOk()
            // Sin repetidos y en orden.
            ->assertJsonPath('data.dias', [2, 5])
            ->assertJsonPath('data.items.0.cantidad', 3);
    }

    public function test_el_martes_aparece_el_pedido_solo(): void
    {
        $cliente = $this->cliente(['nombre' => 'Doña María']);
        $this->guardarRutina($cliente);

        $this->assertSame(1, $this->generar());

        $pedido = Pedido::where('cliente_id', $cliente->id)->first();

        $this->assertNotNull($pedido);
        $this->assertSame('rutina', $pedido->origen);
        $this->assertSame($this->martes->toDateString(), $pedido->fecha_entrega->toDateString());
        $this->assertSame('30.00', $pedido->total_estimado);
        // Va a la ruta del cliente, que es a donde iría de todas formas.
        $this->assertSame($this->ruta->id, $pedido->ruta_id);
        $this->assertSame(Pedido::ESTADO_ASIGNADO, $pedido->estado);
    }

    public function test_el_miercoles_no_aparece_nada(): void
    {
        $this->guardarRutina($this->cliente());

        $this->assertSame(0, $this->generar($this->martes->copy()->addDay()));
        $this->assertDatabaseCount('pedidos', 0);
    }

    public function test_correr_dos_veces_el_mismo_dia_no_duplica(): void
    {
        $this->guardarRutina($this->cliente());

        $this->assertSame(1, $this->generar());
        $this->assertSame(0, $this->generar());
        $this->assertDatabaseCount('pedidos', 1);
    }

    public function test_la_semana_siguiente_si_vuelve_a_armarse(): void
    {
        $this->guardarRutina($this->cliente());

        $this->assertSame(1, $this->generar());
        $this->assertSame(1, $this->generar($this->martes->copy()->addWeek()));
        $this->assertDatabaseCount('pedidos', 2);
    }

    public function test_si_alguien_ya_lo_anoto_a_mano_la_rutina_no_insiste(): void
    {
        $cliente = $this->cliente();
        $this->guardarRutina($cliente);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), [
                'cliente_id' => $cliente->id,
                'fecha_entrega' => $this->martes->toDateString(),
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 5]],
            ])
            ->assertCreated();

        $this->assertSame(0, $this->generar());
        $this->assertDatabaseCount('pedidos', 1);
    }

    public function test_una_rutina_apagada_no_arma_nada(): void
    {
        $cliente = $this->cliente();
        $this->guardarRutina($cliente, ['activo' => false]);

        $this->assertSame(0, $this->generar());
    }

    public function test_un_cliente_dado_de_baja_no_arma_nada(): void
    {
        $cliente = $this->cliente(['activo' => false]);
        $this->guardarRutina($cliente);

        $this->assertSame(0, $this->generar());
    }

    public function test_el_precio_pactado_del_cliente_manda_sobre_el_de_lista(): void
    {
        $cliente = $this->cliente();
        $cliente->precios()->create([
            'empresa_id' => $this->empresa->id,
            'producto_id' => $this->garrafon->id,
            'precio' => 12,
        ]);

        $this->guardarRutina($cliente);
        $this->generar();

        $this->assertSame('24.00', Pedido::first()->total_estimado);
    }

    public function test_guardar_otra_vez_reemplaza_la_rutina_sin_duplicarla(): void
    {
        $cliente = $this->cliente();

        $this->guardarRutina($cliente);
        $this->guardarRutina($cliente, ['dias' => [3], 'items' => [
            ['producto_id' => $this->garrafon->id, 'cantidad' => 9],
        ]]);

        $this->assertDatabaseCount('rutinas_pedido', 1);
        $this->assertDatabaseCount('rutinas_pedido_items', 1);
        $this->assertSame([3], RutinaPedido::first()->dias);
    }

    public function test_una_rutina_sin_dias_no_pasa(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.clientes.rutina.guardar', $this->cliente()), [
                'dias' => [],
                'forma_pago_prevista' => 'contado',
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 2]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('dias');
    }

    public function test_el_repartidor_no_toca_las_rutinas(): void
    {
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($repartidor, 'sanctum')
            ->getJson(route('api.v1.rutinas.index'))
            ->assertForbidden();
    }

    public function test_el_listado_de_rutinas_se_puede_filtrar_por_dia(): void
    {
        $martes = $this->cliente(['nombre' => 'La del martes']);
        $this->guardarRutina($martes, ['dias' => [2]]);

        $viernes = $this->cliente(['nombre' => 'La del viernes']);
        $this->guardarRutina($viernes, ['dias' => [5]]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.rutinas.index', ['dia' => 5]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cliente.nombre', 'La del viernes');
    }
}
