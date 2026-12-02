<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Reproduce el cuadre de la Ruta 2 del diseño: salió con 90 garrafones,
 * vendió 72 de contado y 9 al crédito, regresó con 9, debía entregar
 * Q 1,215 y entregó Q 1,170. Faltan Q 45.
 */
class CuadreDeRutaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Empleado $pedro;

    private JornadaRuta $jornada;

    private Producto $garrafon;

    private Cliente $tienda;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $this->pedro = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Pedro Hernández',
        ]);

        $ruta = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Ruta 2 · Barberena',
        ]);

        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);

        $this->tienda = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Restaurante La Cabaña',
            'permite_credito' => true,
            'limite_credito' => 2000,
        ]);

        $this->jornada = JornadaRuta::findOrFail(
            $this->actingAs($this->admin, 'sanctum')
                ->postJson(route('api.v1.jornadas.store'), [
                    'ruta_id' => $ruta->id,
                    'repartidor_id' => $this->pedro->id,
                    'carga' => [['producto_id' => $this->garrafon->id, 'cantidad' => 90]],
                ])->json('data.id'),
        );
    }

    private function venderEnRuta(int $cantidad, string $formaPago, int $entregados, int $recibidos): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => $formaPago,
                'cliente_id' => $this->tienda->id,
                'envases_entregados' => $entregados,
                'envases_recibidos' => $recibidos,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => $cantidad]],
            ])->assertCreated();
    }

    /** Deja la jornada igual que el boceto, lista para cerrar. */
    private function correrElDia(): void
    {
        $this->venderEnRuta(72, Venta::PAGO_CONTADO, entregados: 72, recibidos: 65);
        $this->venderEnRuta(9, Venta::PAGO_CREDITO, entregados: 9, recibidos: 9);

        // Un cliente de días anteriores le abonó Q 135 en la ruta.
        Cobro::create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $this->tienda->id,
            'jornada_ruta_id' => $this->jornada->id,
            'fecha_hora' => now(),
            'monto' => 135,
            'estado' => 'activo',
        ]);
    }

    private function registrarRegreso(int $regresaron = 9, ?array $conteo = null): TestResponse
    {
        $conteo ??= [
            ['denominacion' => 100, 'cantidad' => 8],
            ['denominacion' => 50, 'cantidad' => 5],
            ['denominacion' => 20, 'cantidad' => 4],
            ['denominacion' => 10, 'cantidad' => 3],
            ['denominacion' => 5, 'cantidad' => 2],
        ];

        return $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $this->jornada), [
                'regreso' => [['producto_id' => $this->garrafon->id, 'cantidad' => $regresaron]],
                'conteo' => $conteo,
            ]);
    }

    public function test_el_cuadre_reproduce_los_numeros_de_la_ruta_2(): void
    {
        $this->correrElDia();

        $this->registrarRegreso()
            ->assertOk()
            ->assertJsonPath('data.estado', JornadaRuta::ESTADO_EN_CUADRE)
            // Garrafones: 90 salieron, 81 vendidos, 9 de vuelta.
            ->assertJsonPath('data.garrafones.cargados', 90)
            ->assertJsonPath('data.garrafones.vendidos_contado', 72)
            ->assertJsonPath('data.garrafones.vendidos_credito', 9)
            ->assertJsonPath('data.garrafones.regresados', 9)
            ->assertJsonPath('data.garrafones.diferencia', 0)
            ->assertJsonPath('data.garrafones.cuadra', true)
            ->assertJsonPath('data.garrafones.vacios_recibidos', 74)
            ->assertJsonPath('data.garrafones.vacios_esperados', 81)
            // Dinero: Q1,080 de contado + Q135 de cobros = Q1,215.
            ->assertJsonPath('data.dinero.ventas_contado', '1080.00')
            ->assertJsonPath('data.dinero.ventas_credito', '135.00')
            ->assertJsonPath('data.dinero.cobros', '135.00')
            ->assertJsonPath('data.dinero.debe_entregar', '1215.00')
            ->assertJsonPath('data.dinero.entregado', '1170.00')
            ->assertJsonPath('data.dinero.faltante', '45.00')
            ->assertJsonPath('data.dinero.cuadra', false);
    }

    public function test_el_credito_no_cuenta_como_dinero_que_el_repartidor_trae(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $jornada = $this->jornada->fresh();

        // Vendió Q1,215 en producto, pero Q135 quedaron fiados.
        $this->assertSame('135.00', $jornada->monto_ventas_credito);
        $this->assertSame('1215.00', $jornada->monto_debe_entregar);
    }

    public function test_el_conteo_de_billetes_queda_guardado_linea_por_linea(): void
    {
        $this->correrElDia();

        $this->registrarRegreso()
            ->assertOk()
            ->assertJsonPath('data.conteo_efectivo.0.denominacion', '100.00')
            ->assertJsonPath('data.conteo_efectivo.0.cantidad', 8)
            ->assertJsonPath('data.conteo_efectivo.0.subtotal', '800.00');

        $this->assertDatabaseCount('conteos_efectivo', 5);
    }

    public function test_cerrar_con_faltante_exige_decidir_que_se_hace(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('resolucion_faltante');

        $this->assertFalse($this->jornada->fresh()->estaCerrada());
    }

    public function test_descontar_el_faltante_al_repartidor_lo_deja_en_su_planilla(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
                'nota_cierre' => 'El repartidor indica que un cliente pagó de menos',
            ])
            ->assertOk()
            ->assertJsonPath('data.estado', JornadaRuta::ESTADO_CERRADA)
            ->assertJsonPath('data.resolucion_faltante', JornadaRuta::RESOLUCION_DESCUENTO);

        $this->assertDatabaseHas('descuentos_empleado', [
            'empleado_id' => $this->pedro->id,
            'tipo' => 'faltante_cuadre',
            'monto' => 45,
            'estado' => 'pendiente',
        ]);
    }

    public function test_cerrar_como_perdida_justificada_no_le_cobra_al_repartidor(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_PERDIDA,
                'nota_cierre' => 'Se le cayó un billete en la aldea',
            ])
            ->assertOk()
            ->assertJsonPath('data.resolucion_faltante', JornadaRuta::RESOLUCION_PERDIDA);

        $this->assertDatabaseCount('descuentos_empleado', 0);
    }

    public function test_la_perdida_justificada_necesita_explicacion(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_PERDIDA,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nota_cierre');
    }

    public function test_una_ruta_que_cuadra_se_cierra_sin_mas_tramite(): void
    {
        $this->correrElDia();

        // Esta vez entrega los Q1,215 completos.
        $this->registrarRegreso(conteo: [
            ['denominacion' => 100, 'cantidad' => 12],
            ['denominacion' => 5, 'cantidad' => 3],
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [])
            ->assertOk()
            ->assertJsonPath('data.dinero.faltante', '0.00')
            ->assertJsonPath('data.dinero.cuadra', true)
            ->assertJsonPath('data.estado', JornadaRuta::ESTADO_CERRADA);

        $this->assertDatabaseCount('descuentos_empleado', 0);
    }

    public function test_cerrar_devuelve_a_la_bodega_lo_que_no_se_vendio(): void
    {
        $this->correrElDia();

        // Salieron 90 de 500, quedaron 410 en bodega.
        $this->assertSame('410.00', $this->garrafon->fresh()->existencia);

        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
            ])->assertOk();

        // Vuelven los 9 que no se vendieron.
        $this->assertSame('419.00', $this->garrafon->fresh()->existencia);
        $this->assertDatabaseHas('movimientos_inventario', [
            'jornada_ruta_id' => $this->jornada->id,
            'tipo' => 'retorno_ruta',
            'cantidad' => 9,
        ]);
    }

    public function test_los_garrafones_que_no_aparecen_quedan_marcados(): void
    {
        $this->correrElDia();

        // Solo regresaron 5 de los 9 que debían volver.
        $this->registrarRegreso(regresaron: 5);

        $jornada = $this->jornada->fresh();

        $this->assertSame(4, $jornada->diferencia_garrafones);
        $this->assertSame(4, $jornada->carga()->first()->diferencia);
    }

    public function test_no_se_cierra_sin_haber_contado_el_efectivo(): void
    {
        $this->correrElDia();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [])
            ->assertUnprocessable();
    }

    public function test_reabrir_el_cuadre_deshace_el_descuento_y_el_retorno(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
            ])->assertOk();

        $this->assertSame('419.00', $this->garrafon->fresh()->existencia);
        $this->assertDatabaseCount('descuentos_empleado', 1);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.reabrir', $this->jornada), [
                'motivo' => 'Apareció el dinero',
            ])
            ->assertOk()
            ->assertJsonPath('data.estado', JornadaRuta::ESTADO_EN_CUADRE)
            ->assertJsonPath('data.resolucion_faltante', null);

        $this->assertSame('410.00', $this->garrafon->fresh()->existencia);
        $this->assertDatabaseCount('descuentos_empleado', 0);
    }

    public function test_reabrir_deja_escrito_quien_lo_hizo(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
            ])->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.reabrir', $this->jornada), [
                'motivo' => 'Faltaba sincronizar una venta',
            ])->assertOk();

        $nota = $this->jornada->fresh()->nota_cierre;

        $this->assertStringContainsString('Reabierta por', $nota);
        $this->assertStringContainsString($this->admin->name, $nota);
        $this->assertStringContainsString('Faltaba sincronizar una venta', $nota);
    }

    public function test_solo_el_dueno_reabre_un_cuadre(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
            ])->assertOk();

        $operador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($operador, 'sanctum')
            ->putJson(route('api.v1.jornadas.reabrir', $this->jornada), ['motivo' => 'por nada'])
            ->assertForbidden();

        $this->assertTrue($this->jornada->fresh()->estaCerrada());
    }

    public function test_una_venta_que_llega_tarde_no_entra_en_una_ruta_cerrada(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
            ])->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jornada_ruta_id');
    }

    public function test_no_se_cierra_dos_veces(): void
    {
        $this->correrElDia();
        $this->registrarRegreso();

        $datos = ['resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO];

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), $datos)->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), $datos)->assertUnprocessable();

        // El descuento y el retorno a bodega ocurrieron una sola vez.
        $this->assertDatabaseCount('descuentos_empleado', 1);
        $this->assertSame('419.00', $this->garrafon->fresh()->existencia);
    }

    public function test_si_sobra_dinero_no_se_le_cobra_a_nadie(): void
    {
        $this->correrElDia();

        $this->registrarRegreso(conteo: [['denominacion' => 100, 'cantidad' => 13]]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'nota_cierre' => 'Entregó Q85 de más, se revisa mañana',
            ])
            ->assertOk()
            ->assertJsonPath('data.dinero.faltante', '-85.00');

        $this->assertDatabaseCount('descuentos_empleado', 0);
    }

    public function test_no_se_ve_la_jornada_de_otra_purificadora(): void
    {
        $ajena = JornadaRuta::factory()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.jornadas.show', $ajena))
            ->assertNotFound();
    }
}
