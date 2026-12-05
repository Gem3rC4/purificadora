<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\MovimientoGarrafon;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * La pantalla de inicio: los cuatro indicadores, las rutas del día, las
 * alertas, la gráfica de la semana y los pedidos pendientes.
 */
class InicioTest extends TestCase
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
            'existencia' => 5000,
        ]);
    }

    private function vender(int $garrafones, int $haceDias = 0, ?int $jornadaId = null): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => $jornadaId ? Venta::CANAL_RUTA : Venta::CANAL_PLANTA,
                'jornada_ruta_id' => $jornadaId,
                'forma_pago' => Venta::PAGO_CONTADO,
                'fecha_hora' => now()->subDays($haceDias)->toIso8601String(),
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => $garrafones]],
            ])->assertCreated();
    }

    private function inicio(): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')->getJson(route('api.v1.inicio'));
    }

    public function test_el_indicador_de_ventas_compara_contra_el_mismo_dia_de_la_semana_pasada(): void
    {
        $this->vender(10, haceDias: 7);   // Q150 el mismo día la semana pasada
        $this->vender(20);                 // Q300 hoy

        $this->inicio()
            ->assertOk()
            ->assertJsonPath('data.indicadores.ventas_de_hoy.total', 300)
            ->assertJsonPath('data.indicadores.ventas_de_hoy.variacion_vs_semana_pasada', fn ($v) => (float) $v === 100.0);
    }

    public function test_sin_ventas_la_semana_pasada_no_se_inventa_un_porcentaje(): void
    {
        $this->vender(20);

        $this->inicio()
            ->assertJsonPath('data.indicadores.ventas_de_hoy.variacion_vs_semana_pasada', null);
    }

    public function test_los_garrafones_vendidos_se_separan_entre_ruta_y_planta(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $this->vender(46);                                  // planta
        $this->vender(186, jornadaId: $jornada->id);        // ruta

        $this->inicio()
            ->assertJsonPath('data.indicadores.garrafones_vendidos.total', 232)
            ->assertJsonPath('data.indicadores.garrafones_vendidos.en_ruta', 186)
            ->assertJsonPath('data.indicadores.garrafones_vendidos.en_planta', 46);
    }

    public function test_el_indicador_de_garrafones_prestados_marca_los_que_llevan_mucho_fuera(): void
    {
        $viejo = Cliente::factory()->conGarrafones(37)->create(['empresa_id' => $this->empresa->id]);
        $reciente = Cliente::factory()->conGarrafones(5)->create(['empresa_id' => $this->empresa->id]);

        MovimientoGarrafon::create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $viejo->id,
            'fecha_hora' => now()->subDays(60),
            'tipo' => MovimientoGarrafon::TIPO_PRESTAMO,
            'cantidad' => 37,
            'saldo_nuevo' => 37,
        ]);

        MovimientoGarrafon::create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $reciente->id,
            'fecha_hora' => now()->subDays(2),
            'tipo' => MovimientoGarrafon::TIPO_PRESTAMO,
            'cantidad' => 5,
            'saldo_nuevo' => 5,
        ]);

        $this->inicio()
            ->assertJsonPath('data.indicadores.garrafones_prestados.total', 42)
            ->assertJsonPath('data.indicadores.garrafones_prestados.sin_devolver_hace_mucho', 37);
    }

    public function test_las_rutas_de_hoy_traen_su_cuadre(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();
        $this->vender(10, jornadaId: $jornada->id);

        $this->inicio()
            ->assertJsonCount(1, 'data.rutas_de_hoy')
            ->assertJsonPath('data.rutas_de_hoy.0.dinero.debe_entregar', '150.00')
            ->assertJsonPath('data.rutas_de_hoy.0.estado', JornadaRuta::ESTADO_EN_RUTA);
    }

    public function test_una_ruta_con_faltante_sale_como_alerta(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();
        $this->vender(10, jornadaId: $jornada->id);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $jornada), [
                'regreso' => [],
                'conteo' => [['denominacion' => 100, 'cantidad' => 1]],
            ])->assertOk();

        $alertas = $this->inicio()->json('data.alertas');
        $faltante = collect($alertas)->firstWhere('tipo', 'faltante_ruta');

        $this->assertNotNull($faltante);
        $this->assertStringContainsString('50.00', $faltante['titulo']);

        // El enlace tiene que llevar a la pantalla del cuadre y no a
        // «Página no encontrada», que es donde caía antes.
        $this->assertSame("/rutas/jornada/{$jornada->id}", $faltante['ir_a']);
    }

    /**
     * La ruta que quedó abierta de otro día: mientras siga así, sus
     * garrafones no están en ningún lado y el camión no puede salir.
     */
    public function test_una_ruta_sin_cerrar_de_otro_dia_sale_como_alerta(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create([
            'fecha' => today()->subDays(2),
            'estado' => JornadaRuta::ESTADO_EN_RUTA,
        ]);

        $alerta = collect($this->inicio()->json('data.alertas'))
            ->firstWhere('tipo', 'ruta_sin_cerrar');

        $this->assertNotNull($alerta);
        $this->assertSame($jornada->id, $alerta['jornada_ruta_id']);
        $this->assertStringContainsString(today()->subDays(2)->format('d/m/Y'), $alerta['titulo']);
        $this->assertSame("/rutas/jornada/{$jornada->id}", $alerta['ir_a']);
    }

    public function test_la_ruta_cerrada_de_otro_dia_no_molesta(): void
    {
        JornadaRuta::factory()->paraEmpresa($this->empresa)->create([
            'fecha' => today()->subDays(2),
            'estado' => JornadaRuta::ESTADO_CERRADA,
        ]);

        $this->assertNull(
            collect($this->inicio()->json('data.alertas'))->firstWhere('tipo', 'ruta_sin_cerrar'),
        );
    }

    public function test_los_creditos_vencidos_salen_como_alerta(): void
    {
        $rosa = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tienda Doña Rosa',
            'permite_credito' => true,
            'limite_credito' => 5000,
            'dias_credito' => 15,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CREDITO,
                'cliente_id' => $rosa->id,
                'fecha_hora' => now()->subDays(40)->toIso8601String(),
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])->assertCreated();

        $alerta = collect($this->inicio()->json('data.alertas'))
            ->firstWhere('tipo', 'creditos_vencidos');

        $this->assertNotNull($alerta);
        $this->assertStringContainsString('1 créditos vencidos', $alerta['titulo']);
        $this->assertSame('Tienda Doña Rosa', $alerta['detalle']);
    }

    public function test_un_producto_bajo_el_minimo_sale_como_alerta(): void
    {
        Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Garrafón escaso',
            'existencia' => 10,
            'existencia_minima' => 80,
        ]);

        $alerta = collect($this->inicio()->json('data.alertas'))
            ->firstWhere('tipo', 'existencia_baja');

        $this->assertNotNull($alerta);
        $this->assertStringContainsString('Garrafón escaso', $alerta['titulo']);
    }

    public function test_la_grafica_trae_siete_dias_incluso_los_que_no_se_vendio(): void
    {
        $this->vender(10, haceDias: 3);
        $this->vender(20);

        $dias = $this->inicio()->json('data.ventas_ultimos_7_dias');

        $this->assertCount(7, $dias);
        $this->assertSame(today()->toDateString(), $dias[6]['fecha']);
        $this->assertEquals(300, $dias[6]['total']);
        $this->assertEquals(150, $dias[3]['total']);
        $this->assertEquals(0, $dias[0]['total']);
    }

    public function test_los_pedidos_pendientes_salen_para_asignarlos(): void
    {
        $cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.pedidos.store'), [
                'cliente_id' => $cliente->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])->assertCreated();

        $this->inicio()
            ->assertJsonCount(1, 'data.pedidos_pendientes')
            ->assertJsonPath('data.pedidos_pendientes.0.estado', Pedido::ESTADO_PENDIENTE);
    }

    public function test_el_inicio_solo_mira_la_propia_purificadora(): void
    {
        $this->vender(20);

        // Otra purificadora vendiendo el mismo día.
        $otra = Empresa::factory()->create();
        $otroAdmin = User::factory()->admin()->deEmpresa($otra)->create();
        $otroProducto = Producto::factory()->garrafon()->create([
            'empresa_id' => $otra->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);

        $this->actingAs($otroAdmin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $otroProducto->id, 'cantidad' => 100]],
            ])->assertCreated();

        $this->inicio()->assertJsonPath('data.indicadores.ventas_de_hoy.total', 300);
    }

    public function test_el_repartidor_no_entra_a_la_pantalla_de_inicio(): void
    {
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($repartidor, 'sanctum')
            ->getJson(route('api.v1.inicio'))
            ->assertForbidden();
    }
}
