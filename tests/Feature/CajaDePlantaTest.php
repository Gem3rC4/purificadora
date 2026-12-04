<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\CorteCaja;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\Gasto;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El cuadre de la caja del mostrador.
 *
 * Cada ruta cuadraba al volver el camión; lo que se vendía en planta no
 * lo contaba nadie contra el sistema, y en una purificadora esa caja es
 * por donde se va el dinero.
 */
class CajaDePlantaTest extends TestCase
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

    public function test_el_corte_del_dia_se_crea_solo_la_primera_vez(): void
    {
        $this->assertDatabaseCount('cortes_caja', 0);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.estado', CorteCaja::ESTADO_ABIERTA);

        // Pedirlo de nuevo no crea un segundo corte del mismo día.
        $this->actingAs($this->admin, 'sanctum')->getJson(route('api.v1.caja.show'))->assertOk();

        $this->assertDatabaseCount('cortes_caja', 1);
    }

    public function test_suma_lo_que_entro_por_el_mostrador(): void
    {
        Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'canal' => Venta::CANAL_PLANTA,
            'fecha_hora' => now(),
            'total' => 150,
            'monto_contado' => 150,
        ]);

        Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'fecha' => today(),
            'monto' => 40,
            'forma_pago' => 'efectivo',
            'pagado_de_caja' => true,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.ventas_contado', fn ($m) => (float) $m === 150.0)
            ->assertJsonPath('data.dinero.gastos', fn ($m) => (float) $m === 40.0)
            ->assertJsonPath('data.dinero.debe_haber', fn ($m) => (float) $m === 110.0);
    }

    public function test_el_recibo_de_la_luz_no_le_abre_un_hueco_a_la_caja(): void
    {
        // Un gasto en efectivo que no salió de la gaveta —se pagó en el
        // banco— no debe aparecer como faltante del mostrador.
        Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'fecha' => today(),
            'monto' => 980,
            'forma_pago' => 'efectivo',
            'pagado_de_caja' => false,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.gastos', fn ($m) => (float) $m === 0.0);
    }

    public function test_lo_de_la_ruta_no_entra_a_la_caja_del_mostrador(): void
    {
        $jornada = $this->jornada();

        Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'canal' => Venta::CANAL_RUTA,
            'jornada_ruta_id' => $jornada->id,
            'fecha_hora' => now(),
            'total' => 500,
            'monto_contado' => 500,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.ventas_contado', fn ($m) => (float) $m === 0.0);
    }

    public function test_el_conteo_de_billetes_dice_cuanto_falta(): void
    {
        Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'canal' => Venta::CANAL_PLANTA,
            'fecha_hora' => now(),
            'total' => 200,
            'monto_contado' => 200,
        ]);

        $corte = $this->corteDeHoy();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.conteo', $corte), [
                'conteo' => [
                    ['denominacion' => 100, 'cantidad' => 1],
                    ['denominacion' => 50, 'cantidad' => 1],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.dinero.contado', fn ($m) => (float) $m === 150.0)
            ->assertJsonPath('data.dinero.faltante', fn ($m) => (float) $m === 50.0);
    }

    public function test_no_se_cierra_un_faltante_sin_decir_que_se_hace_con_el(): void
    {
        Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'canal' => Venta::CANAL_PLANTA,
            'fecha_hora' => now(),
            'total' => 200,
            'monto_contado' => 200,
        ]);

        $corte = $this->corteDeHoy();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.conteo', $corte), [
                'conteo' => [['denominacion' => 100, 'cantidad' => 1]],
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.cerrar', $corte))
            ->assertStatus(422)
            ->assertJsonValidationErrors('resolucion_faltante');
    }

    public function test_el_faltante_se_le_puede_descontar_a_quien_atendio(): void
    {
        Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'canal' => Venta::CANAL_PLANTA,
            'fecha_hora' => now(),
            'total' => 200,
            'monto_contado' => 200,
        ]);

        $corte = $this->corteDeHoy();
        $maria = Empleado::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'María']);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.conteo', $corte), [
                'conteo' => [['denominacion' => 100, 'cantidad' => 1]],
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.cerrar', $corte), [
                'resolucion_faltante' => CorteCaja::RESOLUCION_DESCUENTO,
                'responsable_id' => $maria->id,
            ])
            ->assertOk()
            ->assertJsonPath('data.estado', CorteCaja::ESTADO_CERRADA);

        $this->assertDatabaseHas('descuentos_empleado', [
            'empleado_id' => $maria->id,
            'monto' => '100.00',
            'estado' => 'pendiente',
        ]);
    }

    public function test_con_la_caja_cerrada_no_se_puede_seguir_vendiendo(): void
    {
        $corte = $this->corteDeHoy();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.conteo', $corte), [
                'conteo' => [['denominacion' => 100, 'cantidad' => 1]],
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.cerrar', $corte), [
                'nota_cierre' => 'Sobró un billete de cien de ayer.',
            ])
            ->assertOk();

        $producto = Producto::factory()->create(['empresa_id' => $this->empresa->id]);
        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'cliente_id' => $cliente->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $producto->id, 'cantidad' => 1]],
            ])
            ->assertStatus(422);
    }

    public function test_una_caja_cerrada_no_se_vuelve_a_calcular_sola(): void
    {
        $corte = $this->corteDeHoy();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.conteo', $corte), [
                'conteo' => [['denominacion' => 50, 'cantidad' => 1]],
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.cerrar', $corte), ['nota_cierre' => 'Sobró de ayer.'])
            ->assertOk();

        // Una venta que entra tarde no puede mover un corte ya firmado.
        Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'canal' => Venta::CANAL_PLANTA,
            'fecha_hora' => now(),
            'total' => 300,
            'monto_contado' => 300,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.ventas_contado', fn ($m) => (float) $m === 0.0);
    }

    public function test_solo_el_dueno_reabre_la_caja(): void
    {
        $corte = $this->corteDeHoy();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.conteo', $corte), [
                'conteo' => [['denominacion' => 50, 'cantidad' => 1]],
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.cerrar', $corte), ['nota_cierre' => 'Sobró de ayer.'])
            ->assertOk();

        $mostrador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($mostrador, 'sanctum')
            ->putJson(route('api.v1.caja.reabrir', $corte))
            ->assertForbidden();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.reabrir', $corte))
            ->assertOk()
            ->assertJsonPath('data.estado', CorteCaja::ESTADO_ABIERTA);
    }

    public function test_no_se_toca_la_caja_de_otra_purificadora(): void
    {
        $otra = Empresa::factory()->create();
        $suCorte = CorteCaja::factory()->create(['empresa_id' => $otra->id, 'fecha' => today()]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.caja.conteo', $suCorte), [
                'conteo' => [['denominacion' => 100, 'cantidad' => 1]],
            ])
            ->assertNotFound();
    }

    private function corteDeHoy(): CorteCaja
    {
        $this->actingAs($this->admin, 'sanctum')->getJson(route('api.v1.caja.show'))->assertOk();

        return CorteCaja::where('empresa_id', $this->empresa->id)->firstOrFail();
    }

    private function jornada(): JornadaRuta
    {
        return JornadaRuta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'fecha' => today(),
        ]);
    }
}
