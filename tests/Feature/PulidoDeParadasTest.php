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
use Tests\TestCase;

/**
 * Lo que las paradas aportan fuera de la pantalla del repartidor: el
 * corte que se archiva y la planilla del día de pago.
 */
class PulidoDeParadasTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private User $repartidor;

    private JornadaRuta $jornada;

    private Producto $garrafon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $this->repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();
        $this->jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create(['fecha' => today()]);

        Empleado::withoutGlobalScopes()->whereKey($this->jornada->repartidor_id)->update([
            'user_id' => $this->repartidor->id,
            'comision_por_garrafon' => 0.5,
            'salario_base' => 3000,
            'activo' => true,
        ]);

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

    private function cliente(): Cliente
    {
        return Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'ruta_id' => $this->jornada->ruta_id,
        ]);
    }

    private function venderle(Cliente $cliente): void
    {
        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'cliente_id' => $cliente->id,
                'items' => [['producto_id' => $this->garrafon->id, 'cantidad' => 2]],
            ])
            ->assertCreated();
    }

    private function marcar(Cliente $cliente, string $resultado): void
    {
        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.visitas.store'), [
                'jornada_ruta_id' => $this->jornada->id,
                'cliente_id' => $cliente->id,
                'resultado' => $resultado,
            ])
            ->assertCreated();
    }

    public function test_el_corte_impreso_lleva_las_paradas_del_periodo(): void
    {
        $this->venderle($this->cliente());
        $this->marcar($this->cliente(), VisitaRuta::RESULTADO_NO_ESTABA);
        $this->marcar($this->cliente(), VisitaRuta::RESULTADO_NO_QUISO);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte', [
                'desde' => today()->toDateString(),
                'hasta' => today()->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('paradas.total', 3)
            ->assertJsonPath('paradas.atendidas', 1)
            ->assertJsonPath('paradas.no_estaba', 1)
            ->assertJsonPath('paradas.no_quiso', 1)
            ->assertJsonPath('paradas.por_ruta.0.paradas', 3)
            ->assertJsonPath('paradas.por_ruta.0.sin_atender', 2);
    }

    public function test_una_ruta_anulada_no_cuenta_en_el_corte(): void
    {
        $this->marcar($this->cliente(), VisitaRuta::RESULTADO_NO_ESTABA);
        $this->jornada->update(['estado' => JornadaRuta::ESTADO_ANULADA]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte'))
            ->assertOk()
            ->assertJsonPath('paradas.total', 0);
    }

    public function test_la_planilla_dice_cuantas_casas_atendio_cada_quien(): void
    {
        $this->venderle($this->cliente());
        $this->marcar($this->cliente(), VisitaRuta::RESULTADO_NO_ESTABA);

        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index'))
            ->assertOk();

        $fila = collect($respuesta->json('data'))
            ->firstWhere('empleado.id', $this->jornada->repartidor_id);

        $this->assertSame(2, $fila['paradas']);
        $this->assertSame(1, $fila['casas_atendidas']);
    }

    public function test_la_ficha_del_cliente_dice_cuando_compro_por_ultima_vez(): void
    {
        $cliente = $this->cliente();
        $this->venderle($cliente);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.show', $cliente))
            ->assertOk()
            ->assertJsonPath('data.dias_sin_comprar', 0);
    }

    public function test_la_ficha_de_un_cliente_que_nunca_compro_lo_dice_en_nulo(): void
    {
        $cliente = $this->cliente();

        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.show', $cliente))
            ->assertOk();

        $this->assertArrayHasKey('dias_sin_comprar', $respuesta->json('data'));
        $this->assertNull($respuesta->json('data.dias_sin_comprar'));
    }
}
