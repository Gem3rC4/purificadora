<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\MovimientoCredito;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CobroApiTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $operador;

    private Cliente $tienda;

    private Producto $garrafon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->operador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->tienda = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tienda Doña Rosa',
            'permite_credito' => true,
            'limite_credito' => 5000,
            'dias_credito' => 15,
        ]);

        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);
    }

    /** Le fía al cliente y devuelve el cargo que quedó en su cuenta. */
    private function fiar(int $garrafones, ?string $haceCuantosDias = null): MovimientoCredito
    {
        $fecha = $haceCuantosDias ? now()->subDays((int) $haceCuantosDias) : now();

        $id = $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CREDITO,
                'cliente_id' => $this->tienda->id,
                'fecha_hora' => $fecha->toIso8601String(),
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => $garrafones]],
            ])->assertCreated()->json('data.id');

        return MovimientoCredito::where('venta_id', $id)
            ->where('tipo', MovimientoCredito::TIPO_CARGO)
            ->firstOrFail();
    }

    private function cobrar(array $datos): TestResponse
    {
        return $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $this->tienda->id,
                ...$datos,
            ]);
    }

    public function test_el_abono_baja_el_saldo_del_cliente(): void
    {
        $this->fiar(10);   // Q150
        $this->assertSame('150.00', $this->tienda->fresh()->saldo_credito);

        $this->cobrar(['monto' => 50])
            ->assertCreated()
            ->assertJsonPath('data.numero', 'COB-000001')
            ->assertJsonPath('data.monto', '50.00');

        $this->assertSame('100.00', $this->tienda->fresh()->saldo_credito);
    }

    public function test_el_abono_se_aplica_primero_a_la_factura_mas_vieja(): void
    {
        $vieja = $this->fiar(4, haceCuantosDias: '30');   // Q60
        $nueva = $this->fiar(4);                           // Q60

        $this->cobrar(['monto' => 60])->assertCreated();

        $this->assertSame('0.00', $vieja->fresh()->saldo_pendiente);
        $this->assertSame('60.00', $nueva->fresh()->saldo_pendiente);
    }

    public function test_un_abono_grande_salda_varias_facturas_en_orden(): void
    {
        $vieja = $this->fiar(4, haceCuantosDias: '30');   // Q60
        $nueva = $this->fiar(4);                           // Q60

        $this->cobrar(['monto' => 90])
            ->assertCreated()
            ->assertJsonCount(2, 'data.aplicaciones');

        $this->assertSame('0.00', $vieja->fresh()->saldo_pendiente);
        $this->assertSame('30.00', $nueva->fresh()->saldo_pendiente);
        $this->assertSame('30.00', $this->tienda->fresh()->saldo_credito);
    }

    public function test_pagar_de_mas_deja_saldo_a_favor_sin_inventar_facturas(): void
    {
        $cargo = $this->fiar(4);   // Q60

        // Cobrar por encima de la deuda va marcado como anticipo.
        $this->cobrar(['monto' => 100, 'es_anticipo' => true])->assertCreated();

        $this->assertSame('0.00', $cargo->fresh()->saldo_pendiente);
        // El saldo negativo es lo que el cliente tiene a favor.
        $this->assertSame('-40.00', $this->tienda->fresh()->saldo_credito);
        $this->assertDatabaseCount('aplicaciones_cobro', 1);
    }

    public function test_el_abono_queda_en_el_historial_de_la_cuenta(): void
    {
        $this->fiar(10);
        $this->cobrar(['monto' => 50])->assertCreated();

        $this->assertDatabaseHas('movimientos_credito', [
            'cliente_id' => $this->tienda->id,
            'tipo' => MovimientoCredito::TIPO_ABONO,
            'monto' => 50,
            'saldo_anterior' => 150,
            'saldo_nuevo' => 100,
        ]);
    }

    public function test_un_abono_de_cero_no_pasa(): void
    {
        $this->cobrar(['monto' => 0])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('monto');
    }

    public function test_un_deposito_necesita_numero_de_boleta(): void
    {
        $this->fiar(10);

        $this->cobrar(['monto' => 50, 'forma_pago' => 'deposito'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('referencia');

        $this->cobrar(['monto' => 50, 'forma_pago' => 'deposito', 'referencia' => 'Boleta 88213'])
            ->assertCreated();
    }

    public function test_el_cobro_en_ruta_entra_al_cuadre_del_repartidor(): void
    {
        $this->fiar(10);
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $this->cobrar(['monto' => 135, 'jornada_ruta_id' => $jornada->id])->assertCreated();

        $jornada->refresh();

        $this->assertSame('135.00', $jornada->monto_cobros);
        // El repartidor trae ese dinero en la bolsa aunque no haya vendido.
        $this->assertSame('135.00', $jornada->monto_debe_entregar);
    }

    public function test_no_se_cobra_en_una_ruta_ya_cerrada(): void
    {
        $this->fiar(10);
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->cerrada()->create();

        $this->cobrar(['monto' => 50, 'jornada_ruta_id' => $jornada->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jornada_ruta_id');

        $this->assertDatabaseCount('cobros', 0);
    }

    public function test_reenviar_el_mismo_cobro_no_lo_duplica(): void
    {
        $this->fiar(10);
        $uuid = (string) Str::uuid();

        $primero = $this->cobrar(['monto' => 50, 'uuid' => $uuid])->assertCreated();

        $this->cobrar(['monto' => 50, 'uuid' => $uuid])
            ->assertOk()
            ->assertJsonPath('data.id', $primero->json('data.id'));

        $this->assertDatabaseCount('cobros', 1);
        $this->assertSame('100.00', $this->tienda->fresh()->saldo_credito);
    }

    public function test_anular_el_abono_devuelve_la_deuda(): void
    {
        $admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $cargo = $this->fiar(10);

        $cobro = $this->cobrar(['monto' => 150])->assertCreated()->json('data.id');
        $this->assertSame('0.00', $cargo->fresh()->saldo_pendiente);

        $this->actingAs($admin, 'sanctum')
            ->putJson(route('api.v1.cobros.anular', $cobro), ['motivo' => 'El cheque rebotó'])
            ->assertOk()
            ->assertJsonPath('data.estado', 'anulado');

        $this->assertSame('150.00', $cargo->fresh()->saldo_pendiente);
        $this->assertSame('150.00', $this->tienda->fresh()->saldo_credito);
        $this->assertDatabaseCount('aplicaciones_cobro', 0);
    }

    public function test_no_se_anula_dos_veces(): void
    {
        $admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $this->fiar(10);
        $cobro = $this->cobrar(['monto' => 150])->json('data.id');

        $this->actingAs($admin, 'sanctum')
            ->putJson(route('api.v1.cobros.anular', $cobro), ['motivo' => 'El cheque rebotó'])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->putJson(route('api.v1.cobros.anular', $cobro), ['motivo' => 'otra vez'])
            ->assertUnprocessable();

        $this->assertSame('150.00', $this->tienda->fresh()->saldo_credito);
    }

    public function test_no_se_anula_un_abono_de_una_ruta_cerrada(): void
    {
        $admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $this->fiar(10);
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $cobro = $this->cobrar(['monto' => 50, 'jornada_ruta_id' => $jornada->id])->json('data.id');

        $jornada->update(['estado' => JornadaRuta::ESTADO_CERRADA]);

        $this->actingAs($admin, 'sanctum')
            ->putJson(route('api.v1.cobros.anular', $cobro), ['motivo' => 'me equivoqué'])
            ->assertUnprocessable();
    }

    public function test_el_repartidor_cobra_pero_no_anula(): void
    {
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();
        $this->fiar(10);

        $cobro = $this->actingAs($repartidor, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $this->tienda->id,
                'monto' => 50,
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($repartidor, 'sanctum')
            ->putJson(route('api.v1.cobros.anular', $cobro), ['motivo' => 'me equivoqué'])
            ->assertForbidden();
    }

    public function test_no_se_cobra_a_un_cliente_de_otra_purificadora(): void
    {
        $ajeno = Cliente::factory()->create();

        $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $ajeno->id,
                'monto' => 50,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cliente_id');
    }

    public function test_no_se_ven_los_cobros_de_otra_purificadora(): void
    {
        $ajeno = Cobro::factory()->create();

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.cobros.show', $ajeno))
            ->assertNotFound();
    }
}
