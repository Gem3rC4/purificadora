<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Gasto;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El corte que la purificadora imprime, firma y archiva a fin de semana
 * o de mes.
 */
class CorteApiTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Producto $garrafon;

    private CategoriaGasto $combustible;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'costo' => 4.50,
            'existencia' => 1000,
        ]);

        $this->combustible = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Combustible',
            'es_de_ruta' => true,
        ]);
    }

    private function vender(int $cantidad): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => 'planta',
                'forma_pago' => 'contado',
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => $cantidad]],
            ])->assertCreated();
    }

    private function gastar(float $monto, string $descripcion, ?string $fecha = null): Gasto
    {
        return Gasto::create([
            'empresa_id' => $this->empresa->id,
            'categoria_gasto_id' => $this->combustible->id,
            'fecha' => $fecha ?? today()->toDateString(),
            'descripcion' => $descripcion,
            'monto' => $monto,
            'con_comprobante' => false,
        ]);
    }

    public function test_el_corte_cuadra_lo_que_entro_contra_lo_que_salio(): void
    {
        $this->vender(100);          // 100 × Q15 = Q1,500 de contado
        $this->gastar(200, 'Diésel del camión');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte'))
            ->assertOk()
            ->assertJsonPath('dinero.entro_de_contado', fn ($monto) => (float) $monto === 1500.0)
            ->assertJsonPath('dinero.salio_en_gastos', fn ($monto) => (float) $monto === 200.0)
            ->assertJsonPath('dinero.quedo_en_caja', fn ($monto) => (float) $monto === 1300.0)
            // 100 × Q4.50 de costo = Q450; deja Q1,050 y menos gastos, Q850.
            ->assertJsonPath('resultado.costo_del_producto', fn ($monto) => (float) $monto === 450.0)
            ->assertJsonPath('resultado.margen_bruto', fn ($monto) => (float) $monto === 1050.0)
            ->assertJsonPath('resultado.ganancia', fn ($monto) => (float) $monto === 850.0);
    }

    public function test_el_corte_trae_cada_gasto_uno_por_uno(): void
    {
        $this->gastar(150, 'Diésel del camión');
        $this->gastar(75, 'Cambio de aceite');
        $this->gastar(40, 'Peaje');

        // Es lo que se revisa contra los recibos: si falta uno, la hoja
        // no sirve para cuadrar la caja.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte'))
            ->assertOk()
            ->assertJsonCount(3, 'gastos.detalle')
            ->assertJsonPath('gastos.total', fn ($monto) => (float) $monto === 265.0)
            ->assertJsonFragment(['descripcion' => 'Cambio de aceite']);
    }

    public function test_los_gastos_de_otro_mes_no_entran_en_el_corte(): void
    {
        $this->gastar(150, 'De este mes');
        $this->gastar(999, 'Del mes pasado', today()->subMonth()->toDateString());

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte', [
                'desde' => today()->startOfMonth()->toDateString(),
                'hasta' => today()->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonCount(1, 'gastos.detalle')
            ->assertJsonPath('gastos.total', fn ($monto) => (float) $monto === 150.0);
    }

    public function test_el_corte_lleva_los_datos_de_la_purificadora(): void
    {
        // Van en la hoja impresa: sin ellos no se sabe de quién es.
        $this->empresa->update(['nit' => '1234567-8', 'municipio' => 'Cuilapa']);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte'))
            ->assertOk()
            ->assertJsonPath('empresa.nombre', $this->empresa->nombre)
            ->assertJsonPath('empresa.nit', '1234567-8')
            // Sin envolver: la respuesta es una hoja, no un recurso suelto.
            ->assertJsonMissingPath('empresa.data');
    }

    public function test_lo_que_quedo_al_credito_no_cuenta_como_dinero_en_caja(): void
    {
        $cliente = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'permite_credito' => true,
            'limite_credito' => 5000,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => 'planta',
                'cliente_id' => $cliente->id,
                'forma_pago' => 'credito',
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 20]],
            ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte'))
            ->assertOk()
            ->assertJsonPath('ventas.totales.ventas', fn ($monto) => (float) $monto === 300.0)
            ->assertJsonPath('ventas.totales.credito', fn ($monto) => (float) $monto === 300.0)
            // Se vendió, pero el dinero no ha entrado.
            ->assertJsonPath('dinero.entro_de_contado', fn ($monto) => (float) $monto === 0.0)
            ->assertJsonPath('dinero.quedo_en_caja', fn ($monto) => (float) $monto === 0.0);
    }

    public function test_un_corte_de_diez_anos_se_rechaza(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte', [
                'desde' => '2016-01-01',
                'hasta' => today()->toDateString(),
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('hasta');
    }

    public function test_el_mostrador_no_ve_el_corte(): void
    {
        $operador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($operador, 'sanctum')
            ->getJson(route('api.v1.reportes.corte'))
            ->assertForbidden();
    }

    public function test_el_corte_de_una_purificadora_no_trae_las_ventas_de_otra(): void
    {
        $this->vender(10);   // Q150 en esta purificadora

        $otra = Empresa::factory()->create();
        $suAdmin = User::factory()->admin()->deEmpresa($otra)->create();

        $this->actingAs($suAdmin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte'))
            ->assertOk()
            ->assertJsonPath('ventas.totales.ventas', fn ($monto) => (float) $monto === 0.0)
            ->assertJsonPath('gastos.total', fn ($monto) => (float) $monto === 0.0)
            ->assertJsonCount(0, 'gastos.detalle');
    }
}
