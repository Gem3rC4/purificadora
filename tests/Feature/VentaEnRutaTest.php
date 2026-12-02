<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\Rutas\RecalcularJornada;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Ventas hechas por el repartidor en la ruta. A diferencia de las de
 * mostrador, no tocan la existencia de planta (el producto ya salió al
 * cargar el camión) y alimentan el cuadre de la jornada.
 */
class VentaEnRutaTest extends TestCase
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

        // El usuario del celular es el repartidor que va en esa ruta.
        Empleado::withoutGlobalScopes()->whereKey($this->jornada->repartidor_id)
            ->update(['user_id' => $this->repartidor->id]);

        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);

        // El camión salió con 90 garrafones.
        $this->jornada->carga()->create([
            'producto_id' => $this->garrafon->id,
            'cantidad_cargada' => 90,
        ]);
    }

    private function cliente(array $atributos = []): Cliente
    {
        return Cliente::factory()->create([...$atributos, 'empresa_id' => $this->empresa->id]);
    }

    private function entregar(array $datos): TestResponse
    {
        return $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 6]],
                ...$datos,
            ]);
    }

    public function test_el_repartidor_puede_registrar_una_entrega(): void
    {
        $cliente = $this->cliente(['nombre' => 'Tienda La Esperanza']);

        $this->entregar(['cliente_id' => $cliente->id])
            ->assertCreated()
            ->assertJsonPath('data.canal', Venta::CANAL_RUTA)
            ->assertJsonPath('data.total', '90.00');
    }

    public function test_la_venta_en_ruta_no_toca_la_existencia_de_planta(): void
    {
        $this->entregar([])->assertCreated();

        // El producto ya había salido al cargar el camión.
        $this->assertSame('500.00', $this->garrafon->fresh()->existencia);
        $this->assertDatabaseCount('movimientos_inventario', 0);
    }

    public function test_la_entrega_descuenta_de_la_carga_del_camion(): void
    {
        $this->entregar([])->assertCreated();

        $carga = $this->jornada->carga()->first();

        $this->assertSame(6, $carga->cantidad_vendida);
        $this->assertSame(84, $carga->cantidadEsperada());
    }

    public function test_la_entrega_alimenta_el_cuadre_de_la_jornada(): void
    {
        $cliente = $this->cliente(['permite_credito' => true, 'limite_credito' => 500]);

        $this->entregar([])->assertCreated();
        $this->entregar([
            'cliente_id' => $cliente->id,
            'forma_pago' => Venta::PAGO_CREDITO,
            'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 3]],
        ])->assertCreated();

        $jornada = $this->jornada->fresh();

        $this->assertSame(9, $jornada->garrafones_vendidos_contado + $jornada->garrafones_vendidos_credito);
        $this->assertSame(6, $jornada->garrafones_vendidos_contado);
        $this->assertSame(3, $jornada->garrafones_vendidos_credito);

        // Solo el contado es dinero que el repartidor trae en la bolsa.
        $this->assertSame('90.00', $jornada->monto_ventas_contado);
        $this->assertSame('45.00', $jornada->monto_ventas_credito);
        $this->assertSame('90.00', $jornada->monto_debe_entregar);
    }

    public function test_la_jornada_marca_los_garrafones_que_no_cuadran(): void
    {
        $this->entregar([])->assertCreated();

        // Regresaron 80 llenos, pero deberían ser 84.
        $this->jornada->carga()->first()->update(['cantidad_regresada' => 80]);
        $this->jornada->refresh();

        (new RecalcularJornada)($this->jornada);

        $jornada = $this->jornada->fresh();

        $this->assertSame(90, $jornada->garrafones_cargados);
        $this->assertSame(4, $jornada->diferencia_garrafones);
    }

    public function test_vender_algo_que_no_salio_cargado_queda_marcado_en_el_cuadre(): void
    {
        $botella = Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Botella 600 ml',
            'tipo' => Producto::TIPO_BOTELLA,
            'precio_base' => 35,
        ]);

        // No se rechaza: el repartidor ya la vendió y hay que poder anotarla.
        $this->entregar([
            'items' => [['producto_id' => $botella->id, 'cantidad' => 2]],
        ])->assertCreated();

        $carga = $this->jornada->carga()->where('producto_id', $botella->id)->first();

        $this->assertSame(0, $carga->cantidad_cargada);
        $this->assertSame(2, $carga->cantidad_vendida);
        $this->assertSame(-2, $carga->diferencia);
    }

    public function test_no_se_registran_ventas_en_una_ruta_ya_cerrada(): void
    {
        $this->jornada->update(['estado' => JornadaRuta::ESTADO_CERRADA]);

        $this->entregar([])->assertUnprocessable()->assertJsonValidationErrors('jornada_ruta_id');

        $this->assertDatabaseCount('ventas', 0);
    }

    public function test_una_venta_en_ruta_necesita_la_jornada(): void
    {
        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jornada_ruta_id');
    }

    public function test_no_se_puede_vender_en_la_jornada_de_otra_purificadora(): void
    {
        $ajena = JornadaRuta::factory()->create();

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $ajena->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 1]],
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('jornada_ruta_id');
    }

    public function test_la_venta_guarda_cuando_se_hizo_en_el_celular(): void
    {
        $momento = now()->subHours(3);

        $this->entregar([
            'creada_en_dispositivo_at' => $momento->toIso8601String(),
        ])->assertCreated();

        $venta = Venta::withoutGlobalScopes()->first();

        $this->assertNotNull($venta->creada_en_dispositivo_at);
        $this->assertNotNull($venta->sincronizada_at);
    }
}
