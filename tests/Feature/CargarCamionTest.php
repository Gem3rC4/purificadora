<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CargarCamionTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $operador;

    private Ruta $ruta;

    private Empleado $repartidor;

    private Producto $garrafon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->operador = User::factory()->operador()->deEmpresa($this->empresa)->create();
        $this->repartidor = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Pedro Hernández',
        ]);
        $this->ruta = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Ruta 2 · Barberena',
            'repartidor_id' => $this->repartidor->id,
        ]);
        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'existencia' => 500,
        ]);
    }

    private function cargar(array $datos = []): TestResponse
    {
        return $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.jornadas.store'), [
                'ruta_id' => $this->ruta->id,
                'repartidor_id' => $this->repartidor->id,
                'carga' => [['producto_id' => $this->garrafon->id, 'cantidad' => 90]],
                ...$datos,
            ]);
    }

    public function test_cargar_el_camion_abre_la_jornada(): void
    {
        $vehiculo = Vehiculo::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->cargar(['vehiculo_id' => $vehiculo->id])
            ->assertCreated()
            ->assertJsonPath('data.estado', JornadaRuta::ESTADO_EN_RUTA)
            ->assertJsonPath('data.ruta.nombre', 'Ruta 2 · Barberena')
            ->assertJsonPath('data.repartidor.nombre', 'Pedro Hernández')
            ->assertJsonPath('data.garrafones.cargados', 90);
    }

    public function test_lo_que_sube_al_camion_sale_de_la_bodega(): void
    {
        $this->cargar()->assertCreated();

        $this->assertSame('410.00', $this->garrafon->fresh()->existencia);
        $this->assertDatabaseHas('movimientos_inventario', [
            'producto_id' => $this->garrafon->id,
            'tipo' => 'salida_ruta',
            'cantidad' => -90,
        ]);
    }

    public function test_una_ruta_no_sale_dos_veces_el_mismo_dia(): void
    {
        $this->cargar()->assertCreated();

        $this->cargar()
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ruta_id');

        $this->assertSame(1, JornadaRuta::withoutGlobalScopes()->count());
    }

    public function test_un_repartidor_no_va_en_dos_camiones_a_la_vez(): void
    {
        $this->cargar()->assertCreated();

        $otraRuta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->cargar(['ruta_id' => $otraRuta->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('repartidor_id');
    }

    public function test_no_se_carga_sin_decir_que_lleva(): void
    {
        $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.jornadas.store'), [
                'ruta_id' => $this->ruta->id,
                'repartidor_id' => $this->repartidor->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('carga');
    }

    public function test_no_se_usa_un_repartidor_de_otra_purificadora(): void
    {
        $ajeno = Empleado::factory()->create();

        $this->cargar(['repartidor_id' => $ajeno->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('repartidor_id');
    }

    public function test_la_recarga_a_media_ruta_suma_a_la_carga(): void
    {
        $jornada = JornadaRuta::findOrFail($this->cargar()->json('data.id'));

        $this->actingAs($this->operador, 'sanctum')
            ->putJson(route('api.v1.jornadas.recargar', $jornada), [
                'carga' => [['producto_id' => $this->garrafon->id, 'cantidad' => 30]],
            ])
            ->assertOk()
            ->assertJsonPath('data.garrafones.cargados', 120);

        $this->assertSame('380.00', $this->garrafon->fresh()->existencia);

        $carga = $jornada->carga()->first();
        $this->assertSame(90, $carga->cantidad_cargada);
        $this->assertSame(30, $carga->cantidad_recargada);
    }

    public function test_el_repartidor_no_carga_el_camion_el_solo(): void
    {
        $usuarioRepartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($usuarioRepartidor, 'sanctum')
            ->postJson(route('api.v1.jornadas.store'), [
                'ruta_id' => $this->ruta->id,
                'repartidor_id' => $this->repartidor->id,
                'carga' => [['producto_id' => $this->garrafon->id, 'cantidad' => 90]],
            ])
            ->assertForbidden();
    }

    public function test_anular_una_ruta_sin_ventas_devuelve_todo_a_la_bodega(): void
    {
        $jornada = JornadaRuta::findOrFail($this->cargar()->json('data.id'));
        $this->assertSame('410.00', $this->garrafon->fresh()->existencia);

        $this->actingAs($this->operador, 'sanctum')
            ->putJson(route('api.v1.jornadas.anular', $jornada), ['motivo' => 'Se descompuso el camión'])
            ->assertOk()
            ->assertJsonPath('data.estado', JornadaRuta::ESTADO_ANULADA);

        $this->assertSame('500.00', $this->garrafon->fresh()->existencia);
    }

    public function test_no_se_anula_una_ruta_que_ya_vendio(): void
    {
        $jornada = JornadaRuta::findOrFail($this->cargar()->json('data.id'));

        $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => 'ruta',
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => 'contado',
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])->assertCreated();

        $this->actingAs($this->operador, 'sanctum')
            ->putJson(route('api.v1.jornadas.anular', $jornada), ['motivo' => 'Me equivoqué'])
            ->assertUnprocessable();
    }

    public function test_el_listado_del_dia_alimenta_la_pantalla_de_inicio(): void
    {
        $this->cargar()->assertCreated();

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.jornadas.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ruta.nombre', 'Ruta 2 · Barberena')
            ->assertJsonPath('data.0.estado', JornadaRuta::ESTADO_EN_RUTA);
    }
}
