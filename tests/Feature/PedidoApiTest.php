<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PedidoApiTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $operador;

    private Cliente $cliente;

    private Producto $garrafon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->operador = User::factory()->operador()->deEmpresa($this->empresa)->create();
        $this->cliente = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tienda Doña Rosa',
        ]);
        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 100,
        ]);
    }

    private function crearPedido(array $datos = []): TestResponse
    {
        return $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), [
                'cliente_id' => $this->cliente->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
                ...$datos,
            ]);
    }

    public function test_se_anota_un_pedido_que_llego_por_whatsapp(): void
    {
        $this->crearPedido(['origen' => 'whatsapp'])
            ->assertCreated()
            ->assertJsonPath('data.numero', 'PED-000001')
            ->assertJsonPath('data.estado', Pedido::ESTADO_PENDIENTE)
            ->assertJsonPath('data.origen', 'whatsapp')
            ->assertJsonPath('data.total_estimado', '150.00')
            ->assertJsonPath('data.cliente.nombre', 'Tienda Doña Rosa');
    }

    public function test_el_total_estimado_usa_el_precio_pactado_del_cliente(): void
    {
        $this->cliente->precios()->create([
            'empresa_id' => $this->empresa->id,
            'producto_id' => $this->garrafon->id,
            'precio' => 13,
        ]);

        $this->crearPedido()
            ->assertCreated()
            ->assertJsonPath('data.total_estimado', '130.00');
    }

    public function test_un_pedido_necesita_productos(): void
    {
        $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), ['cliente_id' => $this->cliente->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('items');
    }

    public function test_no_se_admite_un_cliente_de_otra_purificadora(): void
    {
        $ajeno = Cliente::factory()->create();

        $this->crearPedido(['cliente_id' => $ajeno->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cliente_id');
    }

    public function test_asignar_a_una_ruta_deja_el_pedido_listo_para_salir(): void
    {
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->actingAs($this->operador, 'sanctum')
            ->putJson(route('api.v1.pedidos.asignar', $pedido), ['ruta_id' => $ruta->id])
            ->assertOk()
            ->assertJsonPath('data.estado', Pedido::ESTADO_ASIGNADO)
            ->assertJsonPath('data.ruta.id', $ruta->id);
    }

    public function test_asignar_a_la_jornada_del_dia_lo_pone_en_el_camion(): void
    {
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $this->actingAs($this->operador, 'sanctum')
            ->putJson(route('api.v1.pedidos.asignar', $pedido), ['jornada_ruta_id' => $jornada->id])
            ->assertOk()
            ->assertJsonPath('data.jornada_ruta_id', $jornada->id)
            ->assertJsonPath('data.ruta.id', $jornada->ruta_id);
    }

    public function test_no_se_asigna_a_una_ruta_ya_cerrada(): void
    {
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->cerrada()->create();

        $this->actingAs($this->operador, 'sanctum')
            ->putJson(route('api.v1.pedidos.asignar', $pedido), ['jornada_ruta_id' => $jornada->id])
            ->assertUnprocessable();
    }

    public function test_entregar_el_pedido_lo_convierte_en_venta(): void
    {
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));

        $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $this->cliente->id,
                'pedido_id' => $pedido->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.pedido_id', $pedido->id);

        $this->assertSame(Pedido::ESTADO_ENTREGADO, $pedido->fresh()->estado);
    }

    public function test_un_pedido_entregado_no_se_vuelve_a_entregar(): void
    {
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));
        $pedido->update(['estado' => Pedido::ESTADO_ENTREGADO]);

        $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'pedido_id' => $pedido->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('ventas', 0);
    }

    public function test_anular_la_venta_deja_el_pedido_otra_vez_pendiente(): void
    {
        $admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));

        $venta = $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $this->cliente->id,
                'pedido_id' => $pedido->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])->json('data.id');

        $this->actingAs($admin, 'sanctum')
            ->putJson(route('api.v1.ventas.anular', $venta), ['motivo' => 'No estaba el cliente'])
            ->assertOk();

        $this->assertSame(Pedido::ESTADO_PENDIENTE, $pedido->fresh()->estado);
    }

    public function test_un_pedido_entregado_ya_no_se_edita(): void
    {
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));
        $pedido->update(['estado' => Pedido::ESTADO_ENTREGADO]);

        $this->actingAs($this->operador, 'sanctum')
            ->putJson(route('api.v1.pedidos.update', $pedido), [
                'cliente_id' => $this->cliente->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertUnprocessable();
    }

    public function test_se_puede_cancelar_un_pedido_con_su_motivo(): void
    {
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));

        $this->actingAs($this->operador, 'sanctum')
            ->putJson(route('api.v1.pedidos.cancelar', $pedido), ['motivo' => 'Ya no lo quiso'])
            ->assertOk()
            ->assertJsonPath('data.estado', Pedido::ESTADO_CANCELADO);

        $this->assertStringContainsString('Ya no lo quiso', $pedido->fresh()->notas);
    }

    public function test_el_listado_de_pendientes_alimenta_la_pantalla_de_inicio(): void
    {
        $this->crearPedido();
        $entregado = Pedido::findOrFail($this->crearPedido()->json('data.id'));
        $entregado->update(['estado' => Pedido::ESTADO_ENTREGADO]);

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.pedidos.index', ['pendientes' => true]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_el_repartidor_anota_pedidos_pero_no_los_cancela(): void
    {
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();
        $pedido = Pedido::findOrFail($this->crearPedido()->json('data.id'));

        $this->actingAs($repartidor, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), [
                'cliente_id' => $this->cliente->id,
                'origen' => 'ruta',
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 2]],
            ])
            ->assertCreated();

        $this->actingAs($repartidor, 'sanctum')
            ->putJson(route('api.v1.pedidos.cancelar', $pedido), ['motivo' => 'no quiso'])
            ->assertForbidden();
    }
}
