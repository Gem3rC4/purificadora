<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\MovimientoGarrafon;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Los envases en poder de los clientes: la pérdida que se escurre
 * garrafón por garrafón.
 */
class GarrafonApiTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
    }

    private function cliente(int $prestados = 0, array $atributos = []): Cliente
    {
        return Cliente::factory()->create([
            ...$atributos,
            'empresa_id' => $this->empresa->id,
            'garrafones_prestados' => $prestados,
        ]);
    }

    private function movimiento(array $datos)
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), $datos);
    }

    // ---------------------------------------------------------------
    // Devoluciones sueltas
    // ---------------------------------------------------------------

    public function test_el_cliente_devuelve_vacios_sin_comprar_nada(): void
    {
        $cliente = $this->cliente(8);

        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
            'cantidad' => 3,
        ])
            ->assertCreated()
            ->assertJsonPath('data.cantidad', -3)
            ->assertJsonPath('data.saldo_anterior', 8)
            ->assertJsonPath('data.saldo_nuevo', 5);

        $this->assertSame(5, $cliente->fresh()->garrafones_prestados);
    }

    public function test_no_se_pueden_devolver_mas_de_los_que_tiene(): void
    {
        $cliente = $this->cliente(3, ['nombre' => 'Tienda Doña Rosa']);

        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
            'cantidad' => 10,
        ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.cantidad.0',
                '«Tienda Doña Rosa» tiene 3 garrafones prestados, no se pueden descontar más. Si el conteo estaba mal, use un ajuste.',
            );

        $this->assertSame(3, $cliente->fresh()->garrafones_prestados);
    }

    // ---------------------------------------------------------------
    // Garrafones perdidos
    // ---------------------------------------------------------------

    public function test_dar_por_perdido_un_garrafon_lo_quita_de_su_cuenta(): void
    {
        $cliente = $this->cliente(5);

        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_PERDIDA,
            'cantidad' => 2,
            'concepto' => 'Se le quebraron',
        ])->assertCreated();

        $this->assertSame(3, $cliente->fresh()->garrafones_prestados);
        $this->assertSame('0.00', $cliente->fresh()->saldo_credito);
    }

    public function test_cobrar_el_envase_perdido_lo_carga_a_su_cuenta(): void
    {
        $cliente = $this->cliente(5, ['dias_credito' => 15]);

        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_PERDIDA,
            'cantidad' => 2,
            'cobrar_al_cliente' => true,
            'precio_envase' => 45,
        ])
            ->assertCreated()
            ->assertJsonPath('data.monto_cobrado', '90.00');

        $this->assertSame('90.00', $cliente->fresh()->saldo_credito);
        $this->assertDatabaseHas('movimientos_credito', [
            'cliente_id' => $cliente->id,
            'tipo' => 'cargo',
            'monto' => 90,
            'concepto' => '2 garrafón(es) no devuelto(s)',
        ]);
    }

    public function test_cobrar_sin_decir_el_precio_no_pasa(): void
    {
        $cliente = $this->cliente(5);

        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_PERDIDA,
            'cantidad' => 2,
            'cobrar_al_cliente' => true,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('precio_envase');

        $this->assertSame(5, $cliente->fresh()->garrafones_prestados);
    }

    // ---------------------------------------------------------------
    // Ajustes
    // ---------------------------------------------------------------

    public function test_un_ajuste_corrige_para_los_dos_lados(): void
    {
        $cliente = $this->cliente(4);

        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_AJUSTE,
            'cantidad' => -4,
            'concepto' => 'Estaban mal contados desde el cambio de sistema',
        ])->assertCreated();

        $this->assertSame(0, $cliente->fresh()->garrafones_prestados);
    }

    public function test_un_ajuste_necesita_explicacion(): void
    {
        $cliente = $this->cliente(4);

        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_AJUSTE,
            'cantidad' => -2,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('concepto');
    }

    public function test_un_ajuste_no_deja_los_garrafones_en_negativo(): void
    {
        $cliente = $this->cliente(2);

        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_AJUSTE,
            'cantidad' => -10,
            'concepto' => 'Corrección',
        ])->assertUnprocessable();
    }

    // ---------------------------------------------------------------
    // Resumen y listados
    // ---------------------------------------------------------------

    public function test_el_resumen_separa_los_que_llevan_tiempo_quietos(): void
    {
        $viejo = $this->cliente(37, ['nombre' => 'Lleva meses']);
        $reciente = $this->cliente(5, ['nombre' => 'Devolvió esta semana']);

        $this->crearMovimiento($viejo, 60);
        $this->crearMovimiento($reciente, 2);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.garrafones.resumen'))
            ->assertOk()
            ->assertJsonPath('data.prestados', 42)
            ->assertJsonPath('data.clientes_con_garrafones', 2)
            ->assertJsonPath('data.sin_movimiento_hace_mucho', 37)
            ->assertJsonPath('data.clientes_sin_movimiento', 1);
    }

    public function test_la_lista_empieza_por_quien_lleva_mas_tiempo_sin_devolver(): void
    {
        $reciente = $this->cliente(5, ['nombre' => 'Devolvió hace poco']);
        $viejo = $this->cliente(10, ['nombre' => 'No devuelve hace meses']);

        $this->crearMovimiento($reciente, 3);
        $this->crearMovimiento($viejo, 90);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.garrafones.prestados'))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.nombre', 'No devuelve hace meses')
            ->assertJsonPath('data.0.dias_sin_movimiento', 90);
    }

    public function test_quien_nunca_ha_tenido_movimiento_sale_de_primero(): void
    {
        $conMovimiento = $this->cliente(5, ['nombre' => 'Con historial']);
        $this->crearMovimiento($conMovimiento, 10);

        $this->cliente(3, ['nombre' => 'Sin historial']);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.garrafones.prestados'))
            ->assertOk()
            ->assertJsonPath('data.0.nombre', 'Sin historial')
            ->assertJsonPath('data.0.dias_sin_movimiento', null);
    }

    public function test_se_pueden_pedir_solo_los_muy_atrasados(): void
    {
        $reciente = $this->cliente(5, ['nombre' => 'Hace 10 días']);
        $viejo = $this->cliente(10, ['nombre' => 'Hace 90 días']);

        $this->crearMovimiento($reciente, 10);
        $this->crearMovimiento($viejo, 90);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.garrafones.prestados', ['dias_minimos' => 60]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Hace 90 días');
    }

    public function test_el_historial_de_un_cliente_sale_del_mas_reciente(): void
    {
        $cliente = $this->cliente(10);

        $this->crearMovimiento($cliente, 30);
        $this->movimiento([
            'cliente_id' => $cliente->id,
            'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
            'cantidad' => 2,
        ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.garrafones', $cliente))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.tipo', MovimientoGarrafon::TIPO_DEVOLUCION);
    }

    public function test_una_venta_tambien_aparece_en_el_historial(): void
    {
        $cliente = $this->cliente();
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'existencia' => 100,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $cliente->id,
                'envases_entregados' => 5,
                'envases_recibidos' => 2,
                'items' => [['producto_id' => $garrafon->id, 'cantidad' => 5]],
            ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.garrafones', $cliente))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.tipo', MovimientoGarrafon::TIPO_PRESTAMO)
            ->assertJsonPath('data.0.cantidad', 3);
    }

    public function test_el_flujo_dice_cuantos_salieron_y_cuantos_volvieron(): void
    {
        $cliente = $this->cliente(20);

        $this->movimiento(['cliente_id' => $cliente->id, 'tipo' => 'devolucion', 'cantidad' => 6])->assertCreated();
        $this->movimiento([
            'cliente_id' => $cliente->id, 'tipo' => 'perdida', 'cantidad' => 2,
            'cobrar_al_cliente' => true, 'precio_envase' => 45,
        ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.garrafones.flujo'))
            ->assertOk()
            ->assertJsonPath('data.devueltos', 6)
            ->assertJsonPath('data.perdidos', 2)
            ->assertJsonPath('data.cobrado_por_perdidos', 90);
    }

    // ---------------------------------------------------------------
    // Aislamiento
    // ---------------------------------------------------------------

    public function test_no_se_toca_el_garrafon_de_otra_purificadora(): void
    {
        $ajeno = Cliente::factory()->conGarrafones(5)->create();

        $this->movimiento([
            'cliente_id' => $ajeno->id,
            'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
            'cantidad' => 1,
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cliente_id');
    }

    public function test_el_resumen_solo_cuenta_los_propios(): void
    {
        $this->cliente(10);
        Cliente::factory()->conGarrafones(999)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.garrafones.resumen'))
            ->assertJsonPath('data.prestados', 10);
    }

    /** Un movimiento de hace N días, para probar la antigüedad. */
    private function crearMovimiento(Cliente $cliente, int $haceDias): void
    {
        MovimientoGarrafon::create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => now()->subDays($haceDias),
            'tipo' => MovimientoGarrafon::TIPO_PRESTAMO,
            'cantidad' => $cliente->garrafones_prestados,
            'saldo_anterior' => 0,
            'saldo_nuevo' => $cliente->garrafones_prestados,
        ]);
    }
}
