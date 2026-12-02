<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\Gasto;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class GastoApiTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $operador;

    private CategoriaGasto $combustible;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->operador = User::factory()->operador()->deEmpresa($this->empresa)->create();
        $this->combustible = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Combustible',
            'es_de_ruta' => true,
        ]);
    }

    private function registrar(array $datos = []): TestResponse
    {
        return $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), [
                'categoria_gasto_id' => $this->combustible->id,
                'descripcion' => 'Diésel del camión',
                'monto' => 200,
                ...$datos,
            ]);
    }

    public function test_se_registra_un_gasto_de_planta(): void
    {
        $this->registrar(['descripcion' => 'Recibo de luz', 'monto' => 850])
            ->assertCreated()
            ->assertJsonPath('data.descripcion', 'Recibo de luz')
            ->assertJsonPath('data.monto', '850.00')
            ->assertJsonPath('data.categoria.nombre', 'Combustible');
    }

    public function test_el_gasto_necesita_categoria_y_monto(): void
    {
        $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), ['descripcion' => 'Algo'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['categoria_gasto_id', 'monto']);
    }

    public function test_no_se_registran_gastos_con_fecha_futura(): void
    {
        $this->registrar(['fecha' => now()->addWeek()->toDateString()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('fecha');
    }

    public function test_decir_que_hay_comprobante_obliga_a_poner_el_numero(): void
    {
        $this->registrar(['con_comprobante' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('numero_comprobante');

        $this->registrar(['con_comprobante' => true, 'numero_comprobante' => 'FAC-9912'])
            ->assertCreated();
    }

    public function test_el_gasto_de_ruta_con_comprobante_baja_lo_que_el_repartidor_debe_entregar(): void
    {
        $jornada = $this->jornadaConUnaVenta();   // Q150 de contado

        $this->assertSame('150.00', $jornada->fresh()->monto_debe_entregar);

        $this->registrar([
            'jornada_ruta_id' => $jornada->id,
            'monto' => 50,
            'con_comprobante' => true,
            'numero_comprobante' => 'FAC-100',
        ])->assertCreated();

        $jornada->refresh();
        $this->assertSame('50.00', $jornada->monto_gastos);
        $this->assertSame('100.00', $jornada->monto_debe_entregar);
    }

    public function test_sin_comprobante_el_repartidor_sigue_debiendo_el_efectivo(): void
    {
        $jornada = $this->jornadaConUnaVenta();

        $this->registrar([
            'jornada_ruta_id' => $jornada->id,
            'monto' => 50,
            'con_comprobante' => false,
        ])->assertCreated();

        $jornada->refresh();
        $this->assertSame('0.00', $jornada->monto_gastos);
        $this->assertSame('150.00', $jornada->monto_debe_entregar);
    }

    public function test_borrar_un_gasto_de_ruta_devuelve_el_cuadre_a_su_lugar(): void
    {
        $jornada = $this->jornadaConUnaVenta();

        $gasto = $this->registrar([
            'jornada_ruta_id' => $jornada->id,
            'monto' => 50,
            'con_comprobante' => true,
            'numero_comprobante' => 'FAC-100',
        ])->json('data.id');

        $this->assertSame('100.00', $jornada->fresh()->monto_debe_entregar);

        $this->actingAs($this->operador, 'sanctum')
            ->deleteJson(route('api.v1.gastos.destroy', $gasto))
            ->assertNoContent();

        $this->assertSame('150.00', $jornada->fresh()->monto_debe_entregar);
    }

    public function test_no_se_registra_un_gasto_en_una_ruta_cerrada(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->cerrada()->create();

        $this->registrar(['jornada_ruta_id' => $jornada->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jornada_ruta_id');
    }

    public function test_no_se_corrige_un_gasto_de_una_ruta_ya_cerrada(): void
    {
        $jornada = $this->jornadaConUnaVenta();

        $gasto = $this->registrar([
            'jornada_ruta_id' => $jornada->id,
            'monto' => 50,
            'con_comprobante' => true,
            'numero_comprobante' => 'FAC-100',
        ])->json('data.id');

        $jornada->update(['estado' => JornadaRuta::ESTADO_CERRADA]);

        $this->actingAs($this->operador, 'sanctum')
            ->deleteJson(route('api.v1.gastos.destroy', $gasto))
            ->assertUnprocessable();
    }

    public function test_los_gastos_se_filtran_por_fecha_y_por_ruta(): void
    {
        $jornada = $this->jornadaConUnaVenta();

        $this->registrar(['monto' => 100]);
        $this->registrar(['jornada_ruta_id' => $jornada->id, 'monto' => 60]);

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.gastos.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.gastos.index', ['solo_de_ruta' => true]))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.monto', '60.00');
    }

    public function test_no_se_elimina_una_categoria_con_gastos(): void
    {
        $admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $this->registrar();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson(route('api.v1.categorias-gasto.destroy', $this->combustible))
            ->assertUnprocessable();
    }

    public function test_el_repartidor_anota_gastos_de_ruta_pero_no_los_borra(): void
    {
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        Empleado::withoutGlobalScopes()->whereKey($jornada->repartidor_id)->update(['user_id' => $repartidor->id]);

        $gasto = $this->actingAs($repartidor, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), [
                'categoria_gasto_id' => $this->combustible->id,
                'descripcion' => 'Diésel',
                'monto' => 200,
                'jornada_ruta_id' => $jornada->id,
                'con_comprobante' => true,
                'numero_comprobante' => 'FAC-77',
            ])
            ->assertCreated()
            ->json('data.id');

        $this->actingAs($repartidor, 'sanctum')
            ->deleteJson(route('api.v1.gastos.destroy', $gasto))
            ->assertForbidden();
    }

    public function test_no_se_ven_los_gastos_de_otra_purificadora(): void
    {
        Gasto::factory()->create();
        $this->registrar();

        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route('api.v1.gastos.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    /** Una ruta abierta con una venta de contado de Q150. */
    private function jornadaConUnaVenta(): JornadaRuta
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);

        $this->actingAs($this->operador, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $garrafon->id, 'cantidad' => 10]],
            ])->assertCreated();

        return $jornada->fresh();
    }
}
