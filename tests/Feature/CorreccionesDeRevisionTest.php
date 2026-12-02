<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Cada prueba de aquí corresponde a un fallo encontrado en la revisión del
 * backend. Están juntas para que quede claro qué protegen y no se pierdan
 * entre las demás.
 */
class CorreccionesDeRevisionTest extends TestCase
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
            'costo' => 4.50,
            'existencia' => 500,
        ]);
    }

    /** Un repartidor con su empleado y su jornada, listos para salir. */
    private function repartidorConRuta(string $nombre): array
    {
        $empleado = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => $nombre,
        ]);

        $usuario = User::factory()->repartidor()->deEmpresa($this->empresa)->create([
            'name' => $nombre,
        ]);

        $empleado->update(['user_id' => $usuario->id]);

        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create([
            'repartidor_id' => $empleado->id,
        ]);

        return [$usuario, $jornada, $empleado];
    }

    private function cargar(Ruta $ruta, Empleado $repartidor, int $cantidad = 90): JornadaRuta
    {
        return JornadaRuta::findOrFail(
            $this->actingAs($this->admin, 'sanctum')
                ->postJson(route('api.v1.jornadas.store'), [
                    'ruta_id' => $ruta->id,
                    'repartidor_id' => $repartidor->id,
                    'carga' => [['producto_id' => $this->garrafon->id, 'cantidad' => $cantidad]],
                ])->assertCreated()->json('data.id'),
        );
    }

    // ---------------------------------------------------------------
    // 1. Un repartidor no toca la ruta de otro
    // ---------------------------------------------------------------

    public function test_un_repartidor_no_reescribe_el_cuadre_de_otro(): void
    {
        [$pedro, $rutaDePedro] = $this->repartidorConRuta('Pedro Hernández');
        [$mario] = $this->repartidorConRuta('Mario García');

        $this->actingAs($pedro, 'sanctum')->postJson(route('api.v1.ventas.store'), [
            'canal' => Venta::CANAL_RUTA,
            'jornada_ruta_id' => $rutaDePedro->id,
            'forma_pago' => Venta::PAGO_CONTADO,
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 72]],
        ])->assertCreated();

        // Pedro entrega sus Q1,080 completos y queda cuadrado.
        $this->actingAs($pedro, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $rutaDePedro), [
                'regreso' => [],
                'conteo' => [
                    ['denominacion' => 100, 'cantidad' => 10],
                    ['denominacion' => 20, 'cantidad' => 4],
                ],
            ])->assertOk();

        $this->assertSame('0.00', $rutaDePedro->fresh()->faltante);

        // Mario intenta reescribir el conteo de la ruta de Pedro.
        $this->actingAs($mario, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $rutaDePedro), [
                'regreso' => [],
                'conteo' => [['denominacion' => 100, 'cantidad' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jornada_ruta_id');

        $this->assertSame('0.00', $rutaDePedro->fresh()->faltante);
    }

    public function test_un_repartidor_no_vende_en_la_ruta_de_otro(): void
    {
        [, $rutaDePedro] = $this->repartidorConRuta('Pedro Hernández');
        [$mario] = $this->repartidorConRuta('Mario García');

        $this->actingAs($mario, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $rutaDePedro->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertUnprocessable();

        $this->assertDatabaseCount('ventas', 0);
    }

    public function test_el_ayudante_si_puede_trabajar_en_la_ruta(): void
    {
        [, $jornada] = $this->repartidorConRuta('Pedro Hernández');
        [$mario, , $empleadoDeMario] = $this->repartidorConRuta('Mario García');

        $jornada->update(['ayudante_id' => $empleadoDeMario->id]);

        $this->actingAs($mario, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertCreated();
    }

    public function test_la_oficina_si_puede_tocar_cualquier_ruta(): void
    {
        [, $jornada] = $this->repartidorConRuta('Pedro Hernández');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $jornada), [
                'regreso' => [],
                'conteo' => [],
            ])
            ->assertOk();
    }

    // ---------------------------------------------------------------
    // 2. Mover un gasto de ruta no lo deja contado en las dos
    // ---------------------------------------------------------------

    public function test_mover_un_gasto_de_ruta_recalcula_tambien_la_ruta_anterior(): void
    {
        $categoria = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Combustible',
            'es_de_ruta' => true,
        ]);

        $rutaA = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();
        $rutaB = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $gasto = $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), [
                'categoria_gasto_id' => $categoria->id,
                'descripcion' => 'Diésel',
                'monto' => 200,
                'jornada_ruta_id' => $rutaA->id,
                'con_comprobante' => true,
                'numero_comprobante' => 'F-1',
            ])->assertCreated()->json('data.id');

        $this->assertSame('200.00', $rutaA->fresh()->monto_gastos);

        // Era de la ruta B, no de la A.
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.gastos.update', $gasto), [
                'categoria_gasto_id' => $categoria->id,
                'descripcion' => 'Diésel',
                'monto' => 200,
                'jornada_ruta_id' => $rutaB->id,
                'con_comprobante' => true,
                'numero_comprobante' => 'F-1',
            ])->assertOk();

        $this->assertSame('0.00', $rutaA->fresh()->monto_gastos);
        $this->assertSame('200.00', $rutaB->fresh()->monto_gastos);
    }

    // ---------------------------------------------------------------
    // 3. Una ruta puede volver a salir el mismo día
    // ---------------------------------------------------------------

    public function test_una_ruta_anulada_puede_volver_a_cargarse_el_mismo_dia(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);
        $repartidor = Empleado::factory()->create(['empresa_id' => $this->empresa->id]);

        $primera = $this->cargar($ruta, $repartidor);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.anular', $primera), [
                'motivo' => 'Se descompuso el camión',
            ])->assertOk();

        // El camión se arregló: la misma ruta sale otra vez.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.jornadas.store'), [
                'ruta_id' => $ruta->id,
                'repartidor_id' => $repartidor->id,
                'carga' => [['producto_id' => $this->garrafon->id, 'cantidad' => 90]],
            ])
            ->assertCreated();
    }

    public function test_una_ruta_cerrada_puede_hacer_un_segundo_viaje(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);
        $repartidor = Empleado::factory()->create(['empresa_id' => $this->empresa->id]);

        $manana = $this->cargar($ruta, $repartidor, 90);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $manana), [
                'regreso' => [['producto_id' => $this->garrafon->id, 'cantidad' => 90]],
                'conteo' => [],
            ])->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $manana), [])->assertOk();

        // Por la tarde vuelve a salir.
        $this->cargar($ruta, $repartidor, 60);

        $this->assertSame(2, JornadaRuta::withoutGlobalScopes()->where('ruta_id', $ruta->id)->count());
    }

    public function test_una_ruta_que_sigue_afuera_no_se_vuelve_a_cargar(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);
        $repartidor = Empleado::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->cargar($ruta, $repartidor);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.jornadas.store'), [
                'ruta_id' => $ruta->id,
                'repartidor_id' => $repartidor->id,
                'carga' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ruta_id');
    }

    // ---------------------------------------------------------------
    // 4. Un dedazo al contar el regreso no infla la bodega
    // ---------------------------------------------------------------

    public function test_no_pueden_regresar_mas_garrafones_de_los_que_salieron(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);
        $repartidor = Empleado::factory()->create(['empresa_id' => $this->empresa->id]);
        $jornada = $this->cargar($ruta, $repartidor, 90);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $jornada), [
                'regreso' => [['producto_id' => $this->garrafon->id, 'cantidad' => 900]],
                'conteo' => [],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('regreso');

        $this->assertSame('410.00', $this->garrafon->fresh()->existencia);
    }

    public function test_el_tope_descuenta_lo_que_ya_se_vendio(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);
        $repartidor = Empleado::factory()->create(['empresa_id' => $this->empresa->id]);
        $jornada = $this->cargar($ruta, $repartidor, 90);

        $this->actingAs($this->admin, 'sanctum')->postJson(route('api.v1.ventas.store'), [
            'canal' => Venta::CANAL_RUTA,
            'jornada_ruta_id' => $jornada->id,
            'forma_pago' => Venta::PAGO_CONTADO,
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 81]],
        ])->assertCreated();

        // Salieron 90 y se vendieron 81: no pueden volver 10.
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $jornada), [
                'regreso' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
                'conteo' => [],
            ])
            ->assertUnprocessable();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $jornada), [
                'regreso' => [['producto_id' => $this->garrafon->id, 'cantidad' => 9]],
                'conteo' => [],
            ])
            ->assertOk();
    }

    // ---------------------------------------------------------------
    // 5. canal y jornada no pueden contradecirse
    // ---------------------------------------------------------------

    public function test_una_venta_de_mostrador_no_puede_traer_una_ruta(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jornada_ruta_id');

        // La existencia no se movió: el agua no salió de la nada.
        $this->assertSame('500.00', $this->garrafon->fresh()->existencia);
    }

    // ---------------------------------------------------------------
    // 6. El resultado de un mes cerrado no cambia
    // ---------------------------------------------------------------

    public function test_subir_el_costo_no_cambia_la_ganancia_de_lo_ya_vendido(): void
    {
        $this->actingAs($this->admin, 'sanctum')->postJson(route('api.v1.ventas.store'), [
            'canal' => Venta::CANAL_PLANTA,
            'forma_pago' => Venta::PAGO_CONTADO,
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 100]],
        ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.resultado'))
            ->assertJsonPath('resultado.costo_del_producto', 450)
            ->assertJsonPath('resultado.ganancia', 1050);

        // Sube el precio del plástico y el dueño actualiza el costo.
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.productos.update', $this->garrafon), [
                'nombre' => $this->garrafon->nombre,
                'tipo' => Producto::TIPO_GARRAFON,
                'precio_base' => 15,
                'costo' => 6,
            ])->assertOk();

        // El reporte de lo ya vendido sigue igual.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.resultado'))
            ->assertJsonPath('resultado.costo_del_producto', 450)
            ->assertJsonPath('resultado.ganancia', 1050);

        $this->assertSame('4.50', VentaItem::first()->costo_unitario);
    }

    public function test_lo_que_se_venda_despues_usa_el_costo_nuevo(): void
    {
        $this->garrafon->update(['costo' => 6]);

        $this->actingAs($this->admin, 'sanctum')->postJson(route('api.v1.ventas.store'), [
            'canal' => Venta::CANAL_PLANTA,
            'forma_pago' => Venta::PAGO_CONTADO,
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 100]],
        ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.resultado'))
            ->assertJsonPath('resultado.costo_del_producto', 600);
    }

    // ---------------------------------------------------------------
    // 9. Anular una ruta deja sus totales al día
    // ---------------------------------------------------------------

    public function test_anular_una_ruta_deja_sus_totales_en_cero(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);
        $repartidor = Empleado::factory()->create(['empresa_id' => $this->empresa->id]);
        $jornada = $this->cargar($ruta, $repartidor, 90);

        $this->assertSame(90, $jornada->fresh()->garrafones_cargados);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.anular', $jornada), ['motivo' => 'Salió por error'])
            ->assertOk();

        $jornada->refresh();

        // Todo volvió a la bodega, así que no quedó nada afuera.
        $this->assertSame(90, $jornada->garrafones_regresados);
        $this->assertSame(0, $jornada->diferencia_garrafones);
    }

    // ---------------------------------------------------------------
    // Extra: el cliente sigue intacto tras todos los cambios
    // ---------------------------------------------------------------

    public function test_una_venta_al_credito_en_ruta_sigue_funcionando_igual(): void
    {
        [$pedro, $jornada] = $this->repartidorConRuta('Pedro Hernández');

        $tienda = Cliente::factory()->conCredito(limite: 2000)->create([
            'empresa_id' => $this->empresa->id,
        ]);

        $this->actingAs($pedro, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => Venta::PAGO_CREDITO,
                'cliente_id' => $tienda->id,
                'envases_entregados' => 9,
                'envases_recibidos' => 7,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 9]],
            ])
            ->assertCreated();

        $this->assertSame('135.00', $tienda->fresh()->saldo_credito);
        $this->assertSame(2, $tienda->fresh()->garrafones_prestados);
    }
}
