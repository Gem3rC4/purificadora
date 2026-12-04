<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Models\VisitaRuta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Las paradas de la ruta: a quién ya se le pasó y a quién no.
 *
 * Lo que se prueba aquí no es una pantalla, es que el repartidor no
 * pierda por dónde iba y que en la planta se sepa cuántas casas se
 * quedaron sin visitar y por qué.
 */
class ParadasDeRutaTest extends TestCase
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

        Empleado::withoutGlobalScopes()->whereKey($this->jornada->repartidor_id)
            ->update(['user_id' => $this->repartidor->id]);

        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);

        $this->jornada->carga()->create([
            'producto_id' => $this->garrafon->id,
            'cantidad_cargada' => 90,
        ]);
    }

    private function cliente(array $atributos = []): Cliente
    {
        return Cliente::factory()->create([
            ...$atributos,
            'empresa_id' => $this->empresa->id,
            'ruta_id' => $this->jornada->ruta_id,
        ]);
    }

    private function anotar(array $datos): TestResponse
    {
        return $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.visitas.store'), [
                'jornada_ruta_id' => $this->jornada->id,
                'resultado' => VisitaRuta::RESULTADO_NO_ESTABA,
                ...$datos,
            ]);
    }

    public function test_el_repartidor_marca_una_casa_donde_no_habia_nadie(): void
    {
        $cliente = $this->cliente(['nombre' => 'Doña Marta']);

        $this->anotar(['cliente_id' => $cliente->id])
            ->assertCreated()
            ->assertJsonPath('data.resultado', VisitaRuta::RESULTADO_NO_ESTABA)
            ->assertJsonPath('data.cliente.nombre', 'Doña Marta');
    }

    public function test_venderle_a_alguien_cierra_su_parada_sin_marcarla_aparte(): void
    {
        $cliente = $this->cliente();

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $cliente->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 2]],
            ])
            ->assertCreated();

        $visita = VisitaRuta::where('cliente_id', $cliente->id)->first();

        $this->assertNotNull($visita);
        $this->assertSame(VisitaRuta::RESULTADO_VISITADO, $visita->resultado);
        $this->assertNotNull($visita->venta_id);
    }

    public function test_la_venta_pesa_mas_que_un_no_estaba_marcado_antes(): void
    {
        $cliente = $this->cliente();

        // Tocó el timbre, no le abrieron, y al rato salió el señor.
        $this->anotar(['cliente_id' => $cliente->id])->assertCreated();

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $cliente->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertCreated();

        $visitas = VisitaRuta::where('cliente_id', $cliente->id)->get();

        $this->assertCount(1, $visitas);
        $this->assertSame(VisitaRuta::RESULTADO_VISITADO, $visitas->first()->resultado);
    }

    public function test_una_marca_que_llega_tarde_no_borra_la_venta(): void
    {
        $cliente = $this->cliente();

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $cliente->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertCreated();

        // La cola del celular manda el «no estaba» que quedó atorado.
        $this->anotar(['cliente_id' => $cliente->id])->assertSuccessful();

        $visita = VisitaRuta::where('cliente_id', $cliente->id)->first();

        $this->assertSame(VisitaRuta::RESULTADO_VISITADO, $visita->resultado);
    }

    public function test_el_mismo_uuid_no_anota_la_parada_dos_veces(): void
    {
        $cliente = $this->cliente();
        $uuid = (string) Str::uuid();

        $this->anotar(['cliente_id' => $cliente->id, 'uuid' => $uuid])->assertCreated();
        $this->anotar(['cliente_id' => $cliente->id, 'uuid' => $uuid])->assertOk();

        $this->assertDatabaseCount('visitas_ruta', 1);
    }

    public function test_pasar_dos_veces_por_la_misma_casa_deja_lo_ultimo(): void
    {
        $cliente = $this->cliente();

        $this->anotar([
            'cliente_id' => $cliente->id,
            'resultado' => VisitaRuta::RESULTADO_NO_ESTABA,
        ])->assertCreated();

        $this->anotar([
            'cliente_id' => $cliente->id,
            'resultado' => VisitaRuta::RESULTADO_NO_QUISO,
        ])->assertSuccessful();

        $this->assertDatabaseCount('visitas_ruta', 1);
        $this->assertSame(
            VisitaRuta::RESULTADO_NO_QUISO,
            VisitaRuta::where('cliente_id', $cliente->id)->value('resultado'),
        );
    }

    public function test_otro_sin_explicacion_no_pasa(): void
    {
        $cliente = $this->cliente();

        $this->anotar([
            'cliente_id' => $cliente->id,
            'resultado' => VisitaRuta::RESULTADO_OTRO,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nota');
    }

    public function test_no_se_anotan_paradas_en_una_ruta_ya_cerrada(): void
    {
        $cliente = $this->cliente();
        $this->jornada->update(['estado' => JornadaRuta::ESTADO_CERRADA]);

        $this->anotar(['cliente_id' => $cliente->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jornada_ruta_id');
    }

    public function test_un_repartidor_no_marca_paradas_en_la_ruta_de_otro(): void
    {
        $otra = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();
        $cliente = $this->cliente();

        $this->anotar(['jornada_ruta_id' => $otra->id, 'cliente_id' => $cliente->id])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jornada_ruta_id');
    }

    public function test_el_cuadre_dice_cuantas_casas_se_quedaron_sin_visitar(): void
    {
        $atendido = $this->cliente();
        $ausente = $this->cliente();
        $this->cliente();   // a este nunca se le pasó

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $atendido->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertCreated();

        $this->anotar(['cliente_id' => $ausente->id])->assertCreated();

        $this->actingAs($this->repartidor, 'sanctum')
            ->getJson(route('api.v1.jornadas.show', $this->jornada))
            ->assertOk()
            ->assertJsonPath('data.paradas.clientes_en_ruta', 3)
            ->assertJsonPath('data.paradas.atendidas', 1)
            ->assertJsonPath('data.paradas.no_estaba', 1)
            ->assertJsonCount(2, 'data.paradas.detalle');
    }

    public function test_el_celular_puede_bajar_las_paradas_ya_anotadas(): void
    {
        $cliente = $this->cliente(['nombre' => 'Don Chepe']);
        $this->anotar(['cliente_id' => $cliente->id])->assertCreated();

        $this->actingAs($this->repartidor, 'sanctum')
            ->getJson(route('api.v1.jornadas.visitas', $this->jornada))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.cliente.nombre', 'Don Chepe');
    }
}
