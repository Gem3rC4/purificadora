<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El estado de cuenta y la cartera vencida: lo que alimenta la alerta
 * «4 créditos vencidos · Q 2,350» de la pantalla de inicio.
 */
class EstadoCuentaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Producto $garrafon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 5000,
        ]);
    }

    private function clienteConCredito(string $nombre, int $diasCredito = 15): Cliente
    {
        return Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => $nombre,
            'permite_credito' => true,
            'limite_credito' => 5000,
            'dias_credito' => $diasCredito,
        ]);
    }

    private function fiar(Cliente $cliente, int $garrafones, int $haceDias = 0): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CREDITO,
                'cliente_id' => $cliente->id,
                'fecha_hora' => now()->subDays($haceDias)->toIso8601String(),
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => $garrafones]],
            ])->assertCreated();
    }

    public function test_el_resumen_separa_lo_vencido_de_lo_que_esta_por_vencer(): void
    {
        $rosa = $this->clienteConCredito('Tienda Doña Rosa');
        $cabana = $this->clienteConCredito('Restaurante La Cabaña');

        // Fiado hace 40 días con 15 de plazo: vencido hace rato.
        $this->fiar($rosa, 10, haceDias: 40);   // Q150
        // Fiado ayer: todavía en plazo.
        $this->fiar($cabana, 20, haceDias: 1);  // Q300

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.creditos.resumen'))
            ->assertOk()
            ->assertJsonPath('data.por_cobrar', 450)
            ->assertJsonPath('data.vencido', 150)
            ->assertJsonPath('data.por_vencer', 300)
            ->assertJsonPath('data.clientes_con_saldo', 2)
            ->assertJsonPath('data.clientes_vencidos', 1);
    }

    public function test_el_resumen_cuenta_los_garrafones_prestados(): void
    {
        Cliente::factory()->conGarrafones(8)->create(['empresa_id' => $this->empresa->id]);
        Cliente::factory()->conGarrafones(4)->create(['empresa_id' => $this->empresa->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.creditos.resumen'))
            ->assertJsonPath('data.garrafones_prestados', 12);
    }

    public function test_la_lista_de_vencidos_ordena_por_lo_que_mas_deben(): void
    {
        $poco = $this->clienteConCredito('Debe poco');
        $mucho = $this->clienteConCredito('Debe mucho');

        $this->fiar($poco, 4, haceDias: 40);    // Q60
        $this->fiar($mucho, 40, haceDias: 40);  // Q600

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.creditos.vencidos'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nombre', 'Debe mucho');
    }

    public function test_se_pueden_pedir_solo_los_muy_atrasados(): void
    {
        $viejo = $this->clienteConCredito('Atrasado 60 días');
        $reciente = $this->clienteConCredito('Atrasado 20 días');

        $this->fiar($viejo, 4, haceDias: 75);
        $this->fiar($reciente, 4, haceDias: 35);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.creditos.vencidos', ['dias_minimos' => 45]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Atrasado 60 días');
    }

    public function test_quien_esta_al_dia_no_sale_en_vencidos(): void
    {
        $alDia = $this->clienteConCredito('Paga puntual');
        $this->fiar($alDia, 10, haceDias: 2);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.creditos.vencidos'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_el_estado_de_cuenta_muestra_cargos_y_abonos_en_orden(): void
    {
        $rosa = $this->clienteConCredito('Tienda Doña Rosa');

        $this->fiar($rosa, 10, haceDias: 5);   // Q150

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $rosa->id,
                'monto' => 50,
            ])->assertCreated();

        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.estado-cuenta', $rosa))
            ->assertOk()
            ->assertJsonPath('cliente.nombre', 'Tienda Doña Rosa')
            ->assertJsonPath('resumen.saldo', 100)
            ->assertJsonPath('resumen.a_favor', 0)
            ->assertJsonPath('resumen.disponible', 4900);

        // El más reciente primero: el abono.
        $this->assertSame('abono', $respuesta->json('movimientos.0.tipo'));
        $this->assertSame('cargo', $respuesta->json('movimientos.1.tipo'));
    }

    public function test_el_estado_de_cuenta_marca_los_cargos_vencidos_y_los_dias(): void
    {
        $rosa = $this->clienteConCredito('Tienda Doña Rosa');
        $this->fiar($rosa, 10, haceDias: 40);

        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.estado-cuenta', $rosa))
            ->assertOk()
            ->assertJsonPath('resumen.vencido', 150)
            ->assertJsonPath('resumen.por_vencer', 0)
            ->assertJsonPath('movimientos.0.vencido', true);

        // Fiado hace 40 días con 15 de plazo: 25 días de atraso.
        $this->assertSame(25, $respuesta->json('movimientos.0.dias_de_atraso'));
    }

    public function test_el_saldo_a_favor_no_se_cuenta_como_deuda(): void
    {
        $rosa = $this->clienteConCredito('Tienda Doña Rosa');
        $this->fiar($rosa, 4);   // Q60

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $rosa->id,
                'monto' => 100,
                'es_anticipo' => true,
            ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.estado-cuenta', $rosa))
            ->assertOk()
            ->assertJsonPath('resumen.saldo', 0)
            ->assertJsonPath('resumen.a_favor', 40);
    }

    public function test_el_resumen_solo_cuenta_la_cartera_propia(): void
    {
        $mio = $this->clienteConCredito('Mi cliente');
        $this->fiar($mio, 10, haceDias: 40);

        // Otra purificadora con su propia cartera vencida.
        Cliente::factory()->conCredito(saldo: 9999)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.creditos.resumen'))
            ->assertOk()
            ->assertJsonPath('data.por_cobrar', 150)
            ->assertJsonPath('data.clientes_con_saldo', 1);
    }

    public function test_no_se_ve_el_estado_de_cuenta_de_un_cliente_ajeno(): void
    {
        $ajeno = Cliente::factory()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.estado-cuenta', $ajeno))
            ->assertNotFound();
    }
}
