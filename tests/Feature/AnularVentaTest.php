<?php

namespace Tests\Feature;

use App\Models\AplicacionCobro;
use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\MovimientoCredito;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AnularVentaTest extends TestCase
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
            'existencia' => 100,
        ]);
    }

    private function cliente(array $atributos = []): Cliente
    {
        return Cliente::factory()->create([...$atributos, 'empresa_id' => $this->empresa->id]);
    }

    private function vender(array $datos = []): Venta
    {
        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 2]],
                ...$datos,
            ])->assertCreated();

        return Venta::findOrFail($respuesta->json('data.id'));
    }

    private function anular(Venta $venta, string $motivo = 'Se equivocó de cliente')
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.ventas.anular', $venta), ['motivo' => $motivo]);
    }

    public function test_anular_marca_la_venta_y_guarda_el_motivo(): void
    {
        $venta = $this->vender();

        $this->anular($venta, 'El cliente devolvió el garrafón')
            ->assertOk()
            ->assertJsonPath('data.estado', Venta::ESTADO_ANULADA)
            ->assertJsonPath('data.motivo_anulacion', 'El cliente devolvió el garrafón');

        // No se borra: el historial tiene que seguir explicando los números.
        $this->assertDatabaseHas('ventas', ['id' => $venta->id, 'estado' => Venta::ESTADO_ANULADA]);
    }

    public function test_el_motivo_es_obligatorio(): void
    {
        $venta = $this->vender();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.ventas.anular', $venta), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('motivo');

        $this->assertSame(Venta::ESTADO_ACTIVA, $venta->fresh()->estado);
    }

    public function test_anular_devuelve_el_producto_a_la_existencia(): void
    {
        $venta = $this->vender();
        $this->assertSame('98.00', $this->garrafon->fresh()->existencia);

        $this->anular($venta)->assertOk();

        $this->assertSame('100.00', $this->garrafon->fresh()->existencia);
        $this->assertDatabaseHas('movimientos_inventario', [
            'venta_id' => $venta->id,
            'tipo' => 'ajuste',
            'cantidad' => 2,
        ]);
    }

    public function test_anular_baja_el_saldo_del_cliente(): void
    {
        $tienda = $this->cliente(['permite_credito' => true, 'limite_credito' => 500]);
        $venta = $this->vender(['cliente_id' => $tienda->id, 'forma_pago' => Venta::PAGO_CREDITO]);

        $this->assertSame('30.00', $tienda->fresh()->saldo_credito);

        $this->anular($venta)->assertOk();

        $this->assertSame('0.00', $tienda->fresh()->saldo_credito);

        $cargo = MovimientoCredito::where('venta_id', $venta->id)
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->first();

        $this->assertSame('0.00', $cargo->fresh()->saldo_pendiente);
        $this->assertDatabaseHas('movimientos_credito', [
            'venta_id' => $venta->id,
            'tipo' => MovimientoCredito::TIPO_AJUSTE,
        ]);
    }

    public function test_anular_devuelve_los_garrafones_prestados(): void
    {
        $cliente = $this->cliente(['garrafones_prestados' => 0]);
        $venta = $this->vender([
            'cliente_id' => $cliente->id,
            'envases_entregados' => 2,
            'envases_recibidos' => 0,
        ]);

        $this->assertSame(2, $cliente->fresh()->garrafones_prestados);

        $this->anular($venta)->assertOk();

        $this->assertSame(0, $cliente->fresh()->garrafones_prestados);
        $this->assertDatabaseHas('movimientos_garrafon', [
            'venta_id' => $venta->id,
            'tipo' => 'ajuste',
            'cantidad' => -2,
        ]);
    }

    public function test_no_se_anula_una_venta_al_credito_que_ya_tiene_abonos(): void
    {
        $tienda = $this->cliente(['permite_credito' => true, 'limite_credito' => 500]);
        $venta = $this->vender(['cliente_id' => $tienda->id, 'forma_pago' => Venta::PAGO_CREDITO]);

        $cargo = MovimientoCredito::where('venta_id', $venta->id)
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->firstOrFail();

        $cobro = Cobro::create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $tienda->id,
            'fecha_hora' => now(),
            'monto' => 10,
        ]);

        AplicacionCobro::create([
            'cobro_id' => $cobro->id,
            'movimiento_cargo_id' => $cargo->id,
            'monto_aplicado' => 10,
        ]);

        $this->anular($venta)->assertUnprocessable();

        $this->assertSame(Venta::ESTADO_ACTIVA, $venta->fresh()->estado);
        $this->assertSame('30.00', $tienda->fresh()->saldo_credito);
    }

    public function test_no_se_anula_una_venta_de_una_ruta_cerrada(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();
        $venta = $this->vender([
            'canal' => Venta::CANAL_RUTA,
            'jornada_ruta_id' => $jornada->id,
        ]);

        $jornada->update(['estado' => JornadaRuta::ESTADO_CERRADA]);

        $this->anular($venta)->assertUnprocessable();

        $this->assertSame(Venta::ESTADO_ACTIVA, $venta->fresh()->estado);
    }

    public function test_anular_una_venta_de_ruta_recalcula_el_cuadre(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();
        $jornada->carga()->create([
            'producto_id' => $this->garrafon->id,
            'cantidad_cargada' => 90,
        ]);

        $venta = $this->vender([
            'canal' => Venta::CANAL_RUTA,
            'jornada_ruta_id' => $jornada->id,
        ]);

        $this->assertSame('30.00', $jornada->fresh()->monto_debe_entregar);

        $this->anular($venta)->assertOk();

        $jornada->refresh();
        $this->assertSame('0.00', $jornada->monto_debe_entregar);
        $this->assertSame(0, $jornada->garrafones_vendidos_contado);
        $this->assertSame(0, $jornada->carga()->first()->cantidad_vendida);
    }

    public function test_no_se_anula_dos_veces(): void
    {
        $venta = $this->vender();

        $this->anular($venta)->assertOk();
        $this->anular($venta)->assertUnprocessable();

        // La existencia se devolvió una sola vez.
        $this->assertSame('100.00', $this->garrafon->fresh()->existencia);
    }

    public function test_el_repartidor_no_puede_anular(): void
    {
        $venta = $this->vender();
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($repartidor, 'sanctum')
            ->putJson(route('api.v1.ventas.anular', $venta), ['motivo' => 'me equivoqué'])
            ->assertForbidden();

        $this->assertSame(Venta::ESTADO_ACTIVA, $venta->fresh()->estado);
    }
}
