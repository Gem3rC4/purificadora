<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ReporteTest extends TestCase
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

        // Se vende a Q15 lo que cuesta Q4.50 producir.
        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'costo' => 4.50,
            'existencia' => 5000,
        ]);
    }

    private function vender(int $garrafones, string $pago = Venta::PAGO_CONTADO, ?int $clienteId = null): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => $pago,
                'cliente_id' => $clienteId,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => $garrafones]],
            ])->assertCreated();
    }

    public function test_el_reporte_de_ventas_separa_contado_de_credito(): void
    {
        $tienda = Cliente::factory()->conCredito(limite: 5000)->create(['empresa_id' => $this->empresa->id]);

        $this->vender(10);                                        // Q150 contado
        $this->vender(10, Venta::PAGO_CREDITO, $tienda->id);      // Q150 crédito

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.ventas'))
            ->assertOk()
            ->assertJsonPath('totales.ventas', 300)
            ->assertJsonPath('totales.contado', 150)
            ->assertJsonPath('totales.credito', 150)
            ->assertJsonPath('totales.numero_de_ventas', 2);
    }

    public function test_el_reporte_se_puede_agrupar_por_producto(): void
    {
        $botella = Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Botella 600 ml',
            'tipo' => Producto::TIPO_BOTELLA,
            'precio_base' => 35,
            'existencia' => 100,
        ]);

        $this->vender(10);   // Q150 en garrafones

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $botella->id, 'cantidad' => 2]],
            ])->assertCreated();

        $detalle = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.ventas', ['agrupar' => 'producto']))
            ->assertOk()
            ->json('detalle');

        // Ordenado por lo que más dinero deja.
        $this->assertSame('Garrafón 5 galones', $detalle[0]['etiqueta']);
        $this->assertSame(10, $detalle[0]['cantidad']);
        $this->assertEquals(150, $detalle[0]['total']);
        $this->assertEquals(70, $detalle[1]['total']);
    }

    public static function agrupaciones(): array
    {
        return [
            'por día' => ['dia'],
            'por producto' => ['producto'],
            'por cliente' => ['cliente'],
            'por ruta' => ['ruta'],
            'por forma de pago' => ['forma_pago'],
        ];
    }

    /**
     * Agrupar por ruta o por cliente obliga a unir otras tablas, y basta
     * con que una columna quede sin calificar para que el reporte reviente.
     */
    #[DataProvider('agrupaciones')]
    public function test_todas_las_agrupaciones_responden(string $agrupar): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])->assertCreated();

        $this->vender(5);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.ventas', ['agrupar' => $agrupar]))
            ->assertOk()
            ->assertJsonPath('totales.ventas', 225)
            ->assertJsonStructure(['detalle' => [['etiqueta', 'cantidad', 'total']]]);
    }

    public function test_agrupar_por_ruta_separa_la_planta_de_cada_camion(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])->assertCreated();

        $this->vender(5);   // mostrador

        $detalle = collect(
            $this->actingAs($this->admin, 'sanctum')
                ->getJson(route('api.v1.reportes.ventas', ['agrupar' => 'ruta']))
                ->assertOk()
                ->json('detalle'),
        )->keyBy('etiqueta');

        $this->assertEqualsWithDelta(75, $detalle['Planta']['total'], 0.01);
        $this->assertEqualsWithDelta(150, $detalle[$jornada->ruta->nombre]['total'], 0.01);
    }

    public function test_el_reporte_agrupa_la_venta_de_mostrador_aparte(): void
    {
        $this->vender(10);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.ventas', ['agrupar' => 'cliente']))
            ->assertOk()
            ->assertJsonPath('detalle.0.etiqueta', 'Mostrador');
    }

    public function test_el_resultado_descuenta_costo_y_gastos_para_dar_la_ganancia(): void
    {
        $this->vender(100);   // Q1,500 de venta, Q450 de costo

        $luz = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Energía eléctrica',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), [
                'categoria_gasto_id' => $luz->id,
                'descripcion' => 'Recibo de luz',
                'monto' => 300,
            ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.resultado'))
            ->assertOk()
            ->assertJsonPath('resultado.ingresos', 1500)
            ->assertJsonPath('resultado.costo_del_producto', 450)
            ->assertJsonPath('resultado.margen_bruto', 1050)
            ->assertJsonPath('resultado.gastos', 300)
            ->assertJsonPath('resultado.ganancia', 750)
            ->assertJsonPath('gastos_por_categoria.0.categoria', 'Energía eléctrica');
    }

    public function test_el_resultado_distingue_lo_cobrado_de_lo_fiado(): void
    {
        $tienda = Cliente::factory()->conCredito(limite: 5000)->create(['empresa_id' => $this->empresa->id]);

        $this->vender(10);
        $this->vender(20, Venta::PAGO_CREDITO, $tienda->id);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.resultado'))
            ->assertOk()
            ->assertJsonPath('resultado.ingresos', 450)
            // La ganancia está en papel: Q300 todavía no entran a la caja.
            ->assertJsonPath('resultado.cobrado_en_efectivo', 150)
            ->assertJsonPath('resultado.quedo_al_credito', 300);
    }

    public function test_una_venta_anulada_no_cuenta_en_los_reportes(): void
    {
        $this->vender(10);
        $this->vender(10);

        $venta = Venta::withoutGlobalScopes()->latest('id')->first();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.ventas.anular', $venta), ['motivo' => 'Se equivocó'])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.ventas'))
            ->assertJsonPath('totales.ventas', 150)
            ->assertJsonPath('totales.numero_de_ventas', 1);
    }

    public function test_el_periodo_por_defecto_es_el_mes_en_curso(): void
    {
        $this->vender(10);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.ventas'))
            ->assertOk()
            ->assertJsonPath('periodo.desde', today()->startOfMonth()->toDateString())
            ->assertJsonPath('periodo.hasta', today()->toDateString());
    }

    public function test_los_reportes_no_mezclan_purificadoras(): void
    {
        $this->vender(10);

        $otra = Empresa::factory()->create();
        $otroAdmin = User::factory()->admin()->deEmpresa($otra)->create();
        $otroProducto = Producto::factory()->garrafon()->create([
            'empresa_id' => $otra->id,
            'existencia' => 500,
        ]);

        $this->actingAs($otroAdmin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $otroProducto->id, 'cantidad' => 999]],
            ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.ventas'))
            ->assertJsonPath('totales.ventas', 150);
    }

    public function test_el_operador_no_ve_el_estado_de_resultados(): void
    {
        $operador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($operador, 'sanctum')
            ->getJson(route('api.v1.reportes.resultado'))
            ->assertForbidden();
    }
}
