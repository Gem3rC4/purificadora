<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Lo que el celular del repartidor se lleva antes de salir.
 *
 * Todo lo que no venga en este paquete, en la aldea no se puede ir a
 * buscar: el precio pactado de un cliente tiene que viajar con él.
 */
class PaqueteDelDiaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $repartidor;

    private JornadaRuta $jornada;

    private Producto $garrafon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();
        $this->jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        Empleado::withoutGlobalScopes()
            ->whereKey($this->jornada->repartidor_id)
            ->update(['user_id' => $this->repartidor->id]);

        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);
    }

    public function test_el_precio_pactado_viaja_con_el_cliente(): void
    {
        $tienda = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Abarrotería El Sol',
            'ruta_id' => $this->jornada->ruta_id,
        ]);

        $tienda->precios()->create([
            'empresa_id' => $this->empresa->id,
            'producto_id' => $this->garrafon->id,
            'precio' => 13,
        ]);

        // Sin esto, el celular cobraría Q15 en la aldea a quien tiene
        // Q13 pactados, y el cuadre saldría mal al volver.
        $this->actingAs($this->repartidor, 'sanctum')
            ->getJson(route('api.v1.clientes.index', [
                'ruta_id' => $this->jornada->ruta_id,
                'con_precios' => 1,
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.precios_especiales.0.precio', '13.00')
            ->assertJsonPath('data.0.precios_especiales.0.producto', 'Garrafón 5 galones');
    }

    public function test_sin_pedirlos_el_listado_no_carga_los_precios(): void
    {
        $tienda = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'ruta_id' => $this->jornada->ruta_id,
        ]);

        $tienda->precios()->create([
            'empresa_id' => $this->empresa->id,
            'producto_id' => $this->garrafon->id,
            'precio' => 13,
        ]);

        // El listado de oficina no los necesita y son una consulta más.
        $this->actingAs($this->repartidor, 'sanctum')
            ->getJson(route('api.v1.clientes.index', ['ruta_id' => $this->jornada->ruta_id]))
            ->assertOk()
            ->assertJsonMissingPath('data.0.precios_especiales');
    }

    public function test_el_repartidor_baja_su_jornada_y_su_ruta(): void
    {
        Cliente::factory()->count(3)->create([
            'empresa_id' => $this->empresa->id,
            'ruta_id' => $this->jornada->ruta_id,
        ]);

        // Otro cliente de la empresa, pero de otra ruta.
        Cliente::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->actingAs($this->repartidor, 'sanctum')
            ->getJson(route('api.v1.jornadas.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $this->jornada->id);

        $this->actingAs($this->repartidor, 'sanctum')
            ->getJson(route('api.v1.clientes.index', ['ruta_id' => $this->jornada->ruta_id]))
            ->assertOk()
            ->assertJsonCount(3, 'data');
    }

    public function test_reenviar_la_cola_no_duplica_las_entregas(): void
    {
        $uuid = (string) Str::uuid();

        $entrega = [
            'uuid' => $uuid,
            'canal' => 'ruta',
            'jornada_ruta_id' => $this->jornada->id,
            'forma_pago' => 'contado',
            'creada_en_dispositivo_at' => now()->subHours(2)->toIso8601String(),
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 6]],
        ];

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), $entrega)
            ->assertCreated();

        // El celular recupera señal y reintenta tres veces seguidas.
        foreach (range(1, 3) as $intento) {
            $this->actingAs($this->repartidor, 'sanctum')
                ->postJson(route('api.v1.ventas.store'), $entrega)
                ->assertOk();
        }

        $this->assertDatabaseCount('ventas', 1);
        $this->assertSame(6, $this->jornada->fresh()->garrafones_vendidos_contado);
    }

    public function test_una_entrega_que_llega_tarde_a_una_ruta_cerrada_se_rechaza(): void
    {
        $this->actingAs($this->repartidor, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $this->jornada), [
                'regreso' => [],
                'conteo' => [],
            ])->assertOk();

        $admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $this->actingAs($admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [])
            ->assertOk();

        // Es el caso que la app tiene que apartar como «rechazado» en vez
        // de reintentar para siempre.
        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'uuid' => (string) Str::uuid(),
                'canal' => 'ruta',
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => 'contado',
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 2]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jornada_ruta_id');
    }
}
