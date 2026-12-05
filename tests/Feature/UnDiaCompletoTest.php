<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\CorteCaja;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Un día entero de la purificadora, de punta a punta.
 *
 * Cada módulo ya tiene su prueba. Lo que aquí se comprueba es otra
 * cosa: que los números amarren cuando pasan de uno a otro. Una venta
 * fiada en el mostrador tiene que aparecer en la cartera; el abono de
 * esa cuenta tiene que bajar el saldo y entrar a la gaveta del día; la
 * compra al crédito no puede tocar la caja hasta que se pague; y lo
 * que el repartidor dejó de entregar tiene que llegar a su planilla.
 *
 * Es la prueba que se rompe cuando dos módulos que por separado están
 * bien dejan de contarse lo mismo.
 */
class UnDiaCompletoTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Producto $garrafon;

    private Empleado $repartidor;

    private Ruta $ruta;

    private int $clienteId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 300,
        ]);

        $this->repartidor = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Pedro Hernández',
            'salario_base' => 3000,
        ]);

        $this->ruta = Ruta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Ruta 1 · El Centro',
        ]);

        $this->clienteId = $this->comoAdmin()
            ->postJson(route('api.v1.clientes.store'), [
                'nombre' => 'Tienda Doña Rosa',
                'tipo' => 'tienda',
                'telefono' => '5555-1234',
                'direccion' => 'Barrio El Centro',
                'ruta_id' => $this->ruta->id,
                'permite_credito' => true,
                'limite_credito' => 1500,
                'dias_credito' => 15,
            ])
            ->assertCreated()
            ->json('data.id');
    }

    private function comoAdmin(): self
    {
        return $this->actingAs($this->admin, 'sanctum');
    }

    public function test_el_dia_del_mostrador_amarra_de_la_venta_al_corte(): void
    {
        // 1. Diez garrafones de contado: Q150 a la gaveta.
        $this->comoAdmin()
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.monto_contado', '150.00');

        // 2. Cuatro fiados a la tienda: Q60 que no entran a la gaveta.
        $this->comoAdmin()
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CREDITO,
                'cliente_id' => $this->clienteId,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 4]],
            ])
            ->assertCreated()
            ->assertJsonPath('data.monto_contado', '0.00')
            ->assertJsonPath('data.monto_credito', '60.00');

        // 3. Esos Q60 son la cartera del día.
        $this->comoAdmin()
            ->getJson(route('api.v1.creditos.resumen'))
            ->assertOk()
            ->assertJsonPath('data.por_cobrar', fn ($m) => (float) $m === 60.0)
            ->assertJsonPath('data.clientes_con_saldo', 1);

        // 4. La tienda abona Q40: el saldo baja a Q20 y el billete entra.
        $this->comoAdmin()
            ->postJson(route('api.v1.cobros.store'), [
                'cliente_id' => $this->clienteId,
                'monto' => 40,
            ])
            ->assertCreated();

        $this->comoAdmin()
            ->getJson(route('api.v1.creditos.resumen'))
            ->assertOk()
            ->assertJsonPath('data.por_cobrar', fn ($m) => (float) $m === 20.0);

        // 5. Se le pagan Q25 de diésel de la gaveta.
        $categoria = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Combustible',
        ]);

        $this->comoAdmin()
            ->postJson(route('api.v1.gastos.store'), [
                'descripcion' => 'Diésel del camión',
                'monto' => 25,
                'categoria_gasto_id' => $categoria->id,
                'forma_pago' => 'efectivo',
                'pagado_de_caja' => true,
            ])
            ->assertCreated();

        /*
         * 6. El corte del día: Q150 de contado más Q40 de abono menos
         * Q25 de diésel son Q165 que tienen que estar en la gaveta.
         */
        $corte = $this->comoAdmin()
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.ventas_contado', fn ($m) => (float) $m === 150.0)
            ->assertJsonPath('data.dinero.cobros', fn ($m) => (float) $m === 40.0)
            ->assertJsonPath('data.dinero.gastos', fn ($m) => (float) $m === 25.0)
            ->assertJsonPath('data.dinero.debe_haber', fn ($m) => (float) $m === 165.0)
            ->json('data.id');

        // 7. Se cuentan los billetes y cuadra al centavo.
        $this->comoAdmin()
            ->putJson(route('api.v1.caja.conteo', $corte), [
                'conteo' => [
                    ['denominacion' => 100, 'cantidad' => 1],
                    ['denominacion' => 50, 'cantidad' => 1],
                    ['denominacion' => 10, 'cantidad' => 1],
                    ['denominacion' => 5, 'cantidad' => 1],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.dinero.faltante', fn ($m) => (float) $m === 0.0)
            ->assertJsonPath('data.dinero.cuadra', true);

        $this->comoAdmin()
            ->putJson(route('api.v1.caja.cerrar', $corte), [])
            ->assertOk()
            ->assertJsonPath('data.estado', CorteCaja::ESTADO_CERRADA);

        // 8. Catorce garrafones salieron de bodega: quedan 286.
        $this->assertSame(286.0, (float) $this->garrafon->fresh()->existencia);
    }

    public function test_lo_comprado_al_credito_sale_de_la_caja_el_dia_que_se_paga(): void
    {
        $categoria = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Insumos',
        ]);

        $proveedor = Proveedor::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Distribuidora El Sol',
            'dias_credito' => 15,
        ]);

        $gastoId = $this->comoAdmin()
            ->postJson(route('api.v1.gastos.store'), [
                'descripcion' => 'Tapones y etiquetas',
                'monto' => 450,
                'categoria_gasto_id' => $categoria->id,
                'proveedor_id' => $proveedor->id,
                'forma_pago' => 'credito',
                'fecha_vencimiento' => today()->addDays(15)->toDateString(),
            ])
            ->assertCreated()
            ->json('data.id');

        // Está en lo que se debe, pero la gaveta sigue intacta.
        $this->comoAdmin()
            ->getJson(route('api.v1.cuentas-por-pagar.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->comoAdmin()
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.gastos', fn ($m) => (float) $m === 0.0);

        // Se le paga en efectivo: ahora sí sale de la gaveta de hoy.
        $this->comoAdmin()
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', $gastoId), [
                'forma_pago' => 'efectivo',
                'pagado_de_caja' => true,
            ])
            ->assertOk()
            ->assertJsonPath('data.por_pagar', false);

        $this->comoAdmin()
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.gastos', fn ($m) => (float) $m === 450.0);

        // Y el proveedor queda sin saldo.
        $this->comoAdmin()
            ->getJson(route('api.v1.cuentas-por-pagar.index'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_el_faltante_de_la_ruta_llega_hasta_la_planilla(): void
    {
        $jornadaId = $this->comoAdmin()
            ->postJson(route('api.v1.jornadas.store'), [
                'ruta_id' => $this->ruta->id,
                'repartidor_id' => $this->repartidor->id,
                'carga' => [['producto_id' => $this->garrafon->id, 'cantidad' => 40]],
            ])
            ->assertCreated()
            ->json('data.id');

        $jornada = JornadaRuta::findOrFail($jornadaId);

        // Vendió 30 de contado: debería traer Q450.
        $this->comoAdmin()
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $this->clienteId,
                'envases_entregados' => 30,
                'envases_recibidos' => 30,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 30]],
            ])
            ->assertCreated();

        // Regresó con 10 garrafones y Q430: faltan Q20.
        $this->comoAdmin()
            ->putJson(route('api.v1.jornadas.regreso', $jornada), [
                'regreso' => [['producto_id' => $this->garrafon->id, 'cantidad' => 10]],
                'conteo' => [
                    ['denominacion' => 100, 'cantidad' => 4],
                    ['denominacion' => 20, 'cantidad' => 1],
                    ['denominacion' => 10, 'cantidad' => 1],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.garrafones.cuadra', true)
            ->assertJsonPath('data.dinero.debe_entregar', fn ($m) => (float) $m === 450.0)
            ->assertJsonPath('data.dinero.entregado', fn ($m) => (float) $m === 430.0)
            ->assertJsonPath('data.dinero.faltante', fn ($m) => (float) $m === 20.0);

        $this->comoAdmin()
            ->putJson(route('api.v1.jornadas.cerrar', $jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
                'nota_cierre' => 'Un cliente le pagó de menos',
            ])
            ->assertOk()
            ->assertJsonPath('data.estado', JornadaRuta::ESTADO_CERRADA);

        // Los Q20 están esperándolo en la planilla de la quincena.
        $this->comoAdmin()
            ->getJson(route('api.v1.planilla.index', [
                'desde' => today()->startOfMonth()->toDateString(),
                'hasta' => today()->endOfMonth()->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.descuentos', fn ($m) => (float) $m === 20.0)
            ->assertJsonPath('data.0.detalle_descuentos.0.tipo', 'faltante_cuadre')
            ->assertJsonPath('data.0.detalle_descuentos.0.ruta', 'Ruta 1 · El Centro');
    }
}
