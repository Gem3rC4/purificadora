<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\MovimientoCredito;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Ventas de mostrador: lo que pasa en la planta cuando alguien llega por
 * su garrafón.
 */
class VentaApiTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $operador;

    private Producto $garrafon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->operador = User::factory()->operador()->deEmpresa($this->empresa)->create();
        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 100,
        ]);
    }

    private function cliente(array $atributos = []): Cliente
    {
        return Cliente::factory()->create([...$atributos, 'empresa_id' => $this->empresa->id]);
    }

    private function vender(array $datos): TestResponse
    {
        return $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 2]],
                ...$datos,
            ]);
    }

    public function test_una_venta_de_contado_cobra_el_precio_de_lista(): void
    {
        $this->vender([])
            ->assertCreated()
            ->assertJsonPath('data.total', '30.00')
            ->assertJsonPath('data.monto_contado', '30.00')
            ->assertJsonPath('data.monto_credito', '0.00')
            ->assertJsonPath('data.estado', Venta::ESTADO_ACTIVA);
    }

    public function test_la_venta_descuenta_la_existencia_de_la_planta(): void
    {
        $this->vender([])->assertCreated();

        $this->assertSame('98.00', $this->garrafon->fresh()->existencia);
        $this->assertDatabaseHas('movimientos_inventario', [
            'producto_id' => $this->garrafon->id,
            'tipo' => 'venta_planta',
            'cantidad' => -2,
        ]);
    }

    public function test_la_venta_lleva_numero_correlativo(): void
    {
        $this->vender([])->assertCreated()->assertJsonPath('data.numero', 'VTA-000001');
        $this->vender([])->assertCreated()->assertJsonPath('data.numero', 'VTA-000002');
    }

    public function test_el_precio_pactado_del_cliente_manda_sobre_el_de_lista(): void
    {
        $tienda = $this->cliente(['nombre' => 'Tienda Doña Rosa']);
        $tienda->precios()->create([
            'empresa_id' => $this->empresa->id,
            'producto_id' => $this->garrafon->id,
            'precio' => 13,
        ]);

        $this->vender(['cliente_id' => $tienda->id])
            ->assertCreated()
            ->assertJsonPath('data.total', '26.00');
    }

    public function test_cobrar_menos_que_el_precio_de_lista_queda_como_descuento(): void
    {
        $this->vender([
            'items' => [[
                'producto_id' => $this->garrafon->id,
                'cantidad' => 2,
                'precio_cobrado' => 14,
            ]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.subtotal', '30.00')
            ->assertJsonPath('data.descuento', '2.00')
            ->assertJsonPath('data.total', '28.00')
            ->assertJsonPath('data.items.0.precio_unitario', '15.00');
    }

    public function test_una_venta_al_credito_carga_la_cuenta_del_cliente(): void
    {
        $tienda = $this->cliente(['permite_credito' => true, 'limite_credito' => 500, 'dias_credito' => 15]);

        $this->vender([
            'cliente_id' => $tienda->id,
            'forma_pago' => Venta::PAGO_CREDITO,
        ])
            ->assertCreated()
            ->assertJsonPath('data.monto_contado', '0.00')
            ->assertJsonPath('data.monto_credito', '30.00');

        $this->assertSame('30.00', $tienda->fresh()->saldo_credito);

        $cargo = MovimientoCredito::where('cliente_id', $tienda->id)->first();
        $this->assertSame(MovimientoCredito::TIPO_CARGO, $cargo->tipo);
        $this->assertSame('30.00', $cargo->saldo_pendiente);
        $this->assertSame(today()->addDays(15)->toDateString(), $cargo->fecha_vencimiento->toDateString());
    }

    public function test_no_se_fia_a_un_cliente_sin_credito_autorizado(): void
    {
        $casa = $this->cliente(['permite_credito' => false]);

        $this->vender(['cliente_id' => $casa->id, 'forma_pago' => Venta::PAGO_CREDITO])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('forma_pago');

        $this->assertDatabaseCount('ventas', 0);
    }

    public function test_no_se_fia_por_encima_del_limite_de_credito(): void
    {
        $tienda = $this->cliente([
            'permite_credito' => true,
            'limite_credito' => 100,
            'saldo_credito' => 90,
        ]);

        $this->vender(['cliente_id' => $tienda->id, 'forma_pago' => Venta::PAGO_CREDITO])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('forma_pago');

        $this->assertSame('90.00', $tienda->fresh()->saldo_credito);
    }

    public function test_no_se_fia_sin_decir_a_quien(): void
    {
        $this->vender(['forma_pago' => Venta::PAGO_CREDITO])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cliente_id');
    }

    public function test_el_pago_mixto_reparte_entre_efectivo_y_credito(): void
    {
        $tienda = $this->cliente(['permite_credito' => true, 'limite_credito' => 500]);

        $this->vender([
            'cliente_id' => $tienda->id,
            'forma_pago' => Venta::PAGO_MIXTO,
            'monto_contado' => 20,
        ])
            ->assertCreated()
            ->assertJsonPath('data.monto_contado', '20.00')
            ->assertJsonPath('data.monto_credito', '10.00');

        $this->assertSame('10.00', $tienda->fresh()->saldo_credito);
    }

    public function test_un_mixto_sin_parte_al_credito_se_rechaza(): void
    {
        $tienda = $this->cliente(['permite_credito' => true, 'limite_credito' => 500]);

        $this->vender([
            'cliente_id' => $tienda->id,
            'forma_pago' => Venta::PAGO_MIXTO,
            'monto_contado' => 30,
        ])->assertUnprocessable();
    }

    public function test_el_garrafon_que_el_cliente_no_devuelve_queda_prestado(): void
    {
        $cliente = $this->cliente(['garrafones_prestados' => 0]);

        $this->vender([
            'cliente_id' => $cliente->id,
            'envases_entregados' => 2,
            'envases_recibidos' => 1,
        ])
            ->assertCreated()
            ->assertJsonPath('data.envases_prestados', 1);

        $this->assertSame(1, $cliente->fresh()->garrafones_prestados);
        $this->assertDatabaseHas('movimientos_garrafon', [
            'cliente_id' => $cliente->id,
            'tipo' => 'prestamo',
            'cantidad' => 1,
            'saldo_nuevo' => 1,
        ]);
    }

    public function test_devolver_mas_vacios_de_los_que_lleva_baja_la_deuda_de_garrafones(): void
    {
        $cliente = $this->cliente(['garrafones_prestados' => 5]);

        $this->vender([
            'cliente_id' => $cliente->id,
            'envases_entregados' => 2,
            'envases_recibidos' => 4,
        ])->assertCreated();

        $this->assertSame(3, $cliente->fresh()->garrafones_prestados);
        $this->assertDatabaseHas('movimientos_garrafon', [
            'cliente_id' => $cliente->id,
            'tipo' => 'devolucion',
            'cantidad' => -2,
        ]);
    }

    public function test_no_se_prestan_garrafones_sin_cliente_a_quien_cobrarlos(): void
    {
        $this->vender(['envases_entregados' => 2, 'envases_recibidos' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cliente_id');

        $this->assertDatabaseCount('ventas', 0);
    }

    public function test_no_se_vende_un_insumo(): void
    {
        $tapones = Producto::factory()->insumo()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tapones',
        ]);

        $this->vender(['items' => [['producto_id' => $tapones->id, 'cantidad' => 1]]])
            ->assertUnprocessable();

        $this->assertDatabaseCount('ventas', 0);
    }

    public function test_si_algo_falla_no_queda_nada_a_medias(): void
    {
        $tienda = $this->cliente(['permite_credito' => false]);

        $this->vender([
            'cliente_id' => $tienda->id,
            'forma_pago' => Venta::PAGO_CREDITO,
            'envases_entregados' => 2,
            'envases_recibidos' => 0,
        ])->assertUnprocessable();

        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('movimientos_credito', 0);
        $this->assertDatabaseCount('movimientos_garrafon', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
        $this->assertSame('100.00', $this->garrafon->fresh()->existencia);
        $this->assertSame(0, $tienda->fresh()->garrafones_prestados);
    }

    public function test_reenviar_la_misma_venta_no_la_duplica(): void
    {
        $uuid = (string) Str::uuid();

        $primera = $this->vender(['uuid' => $uuid])->assertCreated();

        // El celular recupera señal y reintenta el mismo envío.
        $this->vender(['uuid' => $uuid])
            ->assertOk()
            ->assertJsonPath('data.id', $primera->json('data.id'));

        $this->assertDatabaseCount('ventas', 1);
        $this->assertSame('98.00', $this->garrafon->fresh()->existencia);
    }

    public function test_el_listado_filtra_por_fecha_y_excluye_anuladas(): void
    {
        $this->vender([])->assertCreated();
        $anulada = $this->vender([])->assertCreated();

        Venta::find($anulada->json('data.id'))->update(['estado' => Venta::ESTADO_ANULADA]);

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.ventas.index', ['desde' => today()->toDateString()]))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.ventas.index', ['incluir_anuladas' => true]))
            ->assertJsonCount(2, 'data');
    }

    public function test_no_se_ven_las_ventas_de_otra_purificadora(): void
    {
        $ajena = Venta::factory()->create();

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.ventas.show', $ajena))
            ->assertNotFound();
    }
}
