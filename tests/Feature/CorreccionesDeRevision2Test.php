<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Segunda tanda de la revisión: crédito, idempotencia de pedidos y freno
 * de peticiones.
 */
class CorreccionesDeRevision2Test extends TestCase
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
            'existencia' => 50000,
        ]);
    }

    private function fiar(Cliente $cliente, int $garrafones): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CREDITO,
                'cliente_id' => $cliente->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => $garrafones]],
            ]);
    }

    // ---------------------------------------------------------------
    // 1. Un límite en cero no es crédito ilimitado
    // ---------------------------------------------------------------

    public function test_no_se_autoriza_credito_sin_decir_hasta_cuanto(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), [
                'nombre' => 'Tienda Sin Límite',
                'tipo' => 'tienda',
                'permite_credito' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('limite_credito');
    }

    public function test_un_limite_en_cero_no_se_acepta_al_autorizar_credito(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), [
                'nombre' => 'Tienda Sin Límite',
                'tipo' => 'tienda',
                'permite_credito' => true,
                'limite_credito' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('limite_credito');
    }

    public function test_a_un_cliente_con_credito_pero_sin_limite_no_se_le_fia(): void
    {
        // Pudo quedar así de una carga de datos anterior.
        $cliente = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tienda Heredada',
            'permite_credito' => true,
            'limite_credito' => 0,
        ]);

        $this->fiar($cliente, 2000)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('forma_pago');

        $this->assertDatabaseCount('ventas', 0);
        $this->assertSame('0.00', $cliente->fresh()->saldo_credito);
    }

    public function test_sin_credito_autorizado_el_cliente_no_tiene_disponible(): void
    {
        $cliente = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'permite_credito' => false,
            'limite_credito' => 1500,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.show', $cliente))
            ->assertOk()
            ->assertJsonPath('data.credito.disponible', 0);
    }

    // ---------------------------------------------------------------
    // 2. Un abono de más no abre crédito extra
    // ---------------------------------------------------------------

    public function test_un_abono_mayor_que_la_deuda_no_pasa_por_error(): void
    {
        $rosa = Cliente::factory()->conCredito(limite: 1500)->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tienda Doña Rosa',
        ]);

        $this->fiar($rosa, 10)->assertCreated();   // debe Q150

        // Se teclea Q10,000 en vez de Q100.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $rosa->id,
                'monto' => 10000,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('monto');

        $this->assertDatabaseCount('cobros', 0);
        $this->assertSame('150.00', $rosa->fresh()->saldo_credito);
    }

    public function test_el_mensaje_dice_cuanto_debe_de_verdad(): void
    {
        $rosa = Cliente::factory()->conCredito(limite: 1500)->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tienda Doña Rosa',
        ]);

        $this->fiar($rosa, 10)->assertCreated();   // debe Q150

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), ['cliente_id' => $rosa->id, 'monto' => 10000])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.monto.0',
                '«Tienda Doña Rosa» debe Q 150.00 y el abono es de Q 10,000.00. Corrija el monto o márquelo como anticipo.',
            );
    }

    public function test_un_anticipo_marcado_a_proposito_si_se_acepta(): void
    {
        $rosa = Cliente::factory()->conCredito(limite: 1500)->create([
            'empresa_id' => $this->empresa->id,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $rosa->id,
                'monto' => 500,
                'es_anticipo' => true,
            ])
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.estado-cuenta', $rosa))
            ->assertJsonPath('resumen.a_favor', 500)
            ->assertJsonPath('resumen.saldo', 0);
    }

    public function test_un_anticipo_no_sube_el_techo_de_credito(): void
    {
        $rosa = Cliente::factory()->conCredito(limite: 1500)->create([
            'empresa_id' => $this->empresa->id,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $rosa->id,
                'monto' => 10000,
                'es_anticipo' => true,
            ])->assertCreated();

        // Tiene Q10,000 a favor, pero su crédito sigue topado en Q1,500.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.estado-cuenta', $rosa))
            ->assertJsonPath('resumen.a_favor', 10000)
            ->assertJsonPath('resumen.disponible', 1500);
    }

    public function test_el_disponible_que_se_ensena_es_el_que_se_aplica(): void
    {
        $rosa = Cliente::factory()->conCredito(limite: 1500)->create([
            'empresa_id' => $this->empresa->id,
        ]);

        $this->fiar($rosa, 60)->assertCreated();   // debe Q900

        $disponible = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.estado-cuenta', $rosa))
            ->assertOk()
            ->assertJsonPath('resumen.disponible', 600)
            ->json('resumen.disponible');

        // Lo que se le puede fiar es exactamente lo que dice la pantalla.
        $this->fiar($rosa, (int) ($disponible / 15))->assertCreated();
        $this->fiar($rosa, 1)->assertUnprocessable();
    }

    public function test_la_deuda_vencida_si_consume_el_disponible(): void
    {
        $rosa = Cliente::factory()->conCredito(limite: 1500)->create([
            'empresa_id' => $this->empresa->id,
        ]);

        $this->fiar($rosa, 60)->assertCreated();   // Q900

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.show', $rosa))
            ->assertJsonPath('data.credito.disponible', 600);
    }

    // ---------------------------------------------------------------
    // 3. Los pedidos ya no se duplican al reintentar
    // ---------------------------------------------------------------

    public function test_reenviar_el_mismo_pedido_no_lo_duplica(): void
    {
        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);
        $uuid = (string) Str::uuid();

        $cuerpo = [
            'uuid' => $uuid,
            'cliente_id' => $cliente->id,
            'origen' => 'ruta',
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 4]],
        ];

        $primero = $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), $cuerpo)
            ->assertCreated();

        // El celular recupera señal y reintenta.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), $cuerpo)
            ->assertOk()
            ->assertJsonPath('data.id', $primero->json('data.id'));

        $this->assertDatabaseCount('pedidos', 1);
        $this->assertDatabaseCount('pedido_items', 1);
    }

    public function test_sin_uuid_dos_pedidos_iguales_siguen_siendo_dos(): void
    {
        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);

        $cuerpo = [
            'cliente_id' => $cliente->id,
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 4]],
        ];

        // Dos pedidos de verdad del mismo cliente en el mismo día son
        // legítimos: sin uuid no hay forma de distinguirlos de un reintento,
        // y el sistema no debe adivinar.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), $cuerpo)->assertCreated();
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), $cuerpo)->assertCreated();

        $this->assertDatabaseCount('pedidos', 2);
    }

    public function test_el_pedido_reenviado_conserva_su_numero(): void
    {
        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);
        $uuid = (string) Str::uuid();

        $cuerpo = [
            'uuid' => $uuid,
            'cliente_id' => $cliente->id,
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 4]],
        ];

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), $cuerpo)
            ->assertCreated()
            ->assertJsonPath('data.numero', 'PED-000001');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), $cuerpo)
            ->assertOk()
            ->assertJsonPath('data.numero', 'PED-000001');

        $this->assertSame(1, Pedido::withoutGlobalScopes()->count());
    }

    // ---------------------------------------------------------------
    // 4. La API tiene freno
    // ---------------------------------------------------------------

    public function test_la_api_frena_a_quien_la_satura(): void
    {
        RateLimiter::clear('usuario:'.$this->admin->id);

        $codigos = [];

        for ($i = 0; $i < 320; $i++) {
            $codigos[] = $this->actingAs($this->admin, 'sanctum')
                ->getJson(route('api.v1.clientes.index'))
                ->getStatusCode();
        }

        $this->assertContains(429, $codigos, 'La API debería frenar a quien la satura.');
    }

    public function test_el_freno_deja_pasar_una_sincronizacion_normal(): void
    {
        RateLimiter::clear('usuario:'.$this->admin->id);

        // Un repartidor que recupera señal con 40 entregas pendientes no
        // debe toparse con el freno.
        for ($i = 0; $i < 40; $i++) {
            $this->actingAs($this->admin, 'sanctum')
                ->getJson(route('api.v1.clientes.index'))
                ->assertOk();
        }
    }
}
