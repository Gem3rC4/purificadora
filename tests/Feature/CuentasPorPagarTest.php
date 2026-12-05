<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\CorteCaja;
use App\Models\Empresa;
use App\Models\Gasto;
use App\Models\Proveedor;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Lo que la purificadora debe.
 *
 * Lo que importa aquí es que una compra al crédito no toque la caja
 * hasta que se pague de verdad, y que cuando se pague, salga de la
 * gaveta del día del pago y no de la del día de la compra.
 */
class CuentasPorPagarTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private CategoriaGasto $categoria;

    private Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $this->categoria = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Insumos',
        ]);

        $this->proveedor = Proveedor::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Distribuidora El Sol',
            'dias_credito' => 15,
        ]);
    }

    private function comprar(array $datos = []): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), [
                'descripcion' => 'Tapones y etiquetas',
                'monto' => 450,
                'categoria_gasto_id' => $this->categoria->id,
                'proveedor_id' => $this->proveedor->id,
                'forma_pago' => 'credito',
                'fecha_vencimiento' => today()->addDays(15)->toDateString(),
                ...$datos,
            ]);
    }

    public function test_se_anota_a_quien_se_le_debe(): void
    {
        $this->comprar()
            ->assertCreated()
            ->assertJsonPath('data.proveedor.nombre', 'Distribuidora El Sol')
            ->assertJsonPath('data.al_credito', true)
            ->assertJsonPath('data.por_pagar', true)
            ->assertJsonPath('data.fecha_pago', null);
    }

    public function test_lo_comprado_al_credito_no_sale_de_la_caja_todavia(): void
    {
        // Aunque alguien marque la casilla: no ha salido ningún billete.
        $this->comprar(['pagado_de_caja' => true])->assertCreated();

        $this->assertFalse(Gasto::first()->pagado_de_caja);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.gastos', '0.00');
    }

    public function test_la_cuenta_aparece_en_lo_que_se_debe(): void
    {
        $this->comprar()->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.cuentas-por-pagar.index'))
            ->assertOk()
            ->assertJsonPath('totales.por_pagar', fn ($m) => (float) $m === 450.0)
            ->assertJsonPath('totales.cuentas', 1)
            ->assertJsonPath('por_proveedor.0.proveedor', 'Distribuidora El Sol');
    }

    public function test_al_pagarla_deja_de_deberse(): void
    {
        $this->comprar()->assertCreated();
        $gasto = Gasto::first();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', $gasto), [
                'forma_pago' => 'transferencia',
            ])
            ->assertOk()
            ->assertJsonPath('data.por_pagar', false);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.cuentas-por-pagar.index'))
            ->assertOk()
            ->assertJsonPath('totales.por_pagar', fn ($m) => (float) $m === 0.0);
    }

    public function test_pagada_de_la_gaveta_sale_del_corte_del_dia_del_pago(): void
    {
        // Se compró hace una semana, se paga hoy.
        $this->comprar(['fecha' => today()->subWeek()->toDateString()])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', Gasto::first()), [
                'forma_pago' => 'efectivo',
                'pagado_de_caja' => true,
            ])
            ->assertOk();

        // En la caja de hoy sí.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.gastos', '450.00');

        // En la de la semana pasada no: ese día no salió nada.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show', ['fecha' => today()->subWeek()->toDateString()]))
            ->assertOk()
            ->assertJsonPath('data.dinero.gastos', '0.00');
    }

    public function test_no_se_paga_dos_veces_la_misma_cuenta(): void
    {
        $this->comprar()->assertCreated();
        $gasto = Gasto::first();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', $gasto), ['forma_pago' => 'efectivo'])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', $gasto->fresh()), ['forma_pago' => 'efectivo'])
            ->assertStatus(422);
    }

    public function test_un_gasto_que_nunca_fue_al_credito_no_se_paga_desde_aqui(): void
    {
        $this->comprar(['forma_pago' => 'efectivo', 'fecha_vencimiento' => null])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', Gasto::first()), ['forma_pago' => 'efectivo'])
            ->assertStatus(422);
    }

    public function test_lo_vencido_se_separa_de_lo_que_todavia_tiene_plazo(): void
    {
        $this->comprar([
            'fecha' => today()->subDays(40)->toDateString(),
            'fecha_vencimiento' => today()->subDays(10)->toDateString(),
        ])->assertCreated();

        $this->comprar(['monto' => 100])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.cuentas-por-pagar.index'))
            ->assertOk()
            ->assertJsonPath('totales.por_pagar', fn ($m) => (float) $m === 550.0)
            ->assertJsonPath('totales.vencido', fn ($m) => (float) $m === 450.0);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.cuentas-por-pagar.index', ['solo_vencidas' => 1]))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_el_saldo_del_proveedor_es_lo_que_se_le_debe(): void
    {
        $this->comprar()->assertCreated();
        $this->comprar(['monto' => 50, 'forma_pago' => 'efectivo', 'fecha_vencimiento' => null])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.proveedores.index'))
            ->assertOk()
            ->assertJsonPath('data.0.saldo', fn ($m) => (float) $m === 450.0);
    }

    public function test_no_se_repite_el_nombre_de_un_proveedor(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.proveedores.store'), ['nombre' => 'Distribuidora El Sol'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('nombre');
    }

    public function test_el_plazo_no_puede_vencer_antes_de_la_compra(): void
    {
        $this->comprar([
            'fecha' => today()->toDateString(),
            'fecha_vencimiento' => today()->subDay()->toDateString(),
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('fecha_vencimiento');
    }

    public function test_al_credito_hay_que_decir_a_quien_se_le_debe(): void
    {
        $this->comprar(['proveedor_id' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors('proveedor_id');
    }

    public function test_cambiar_la_forma_de_pago_salda_la_cuenta(): void
    {
        $this->comprar()->assertCreated();
        $gasto = Gasto::first();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.gastos.update', $gasto), [
                'descripcion' => $gasto->descripcion,
                'monto' => $gasto->monto,
                'categoria_gasto_id' => $this->categoria->id,
                'proveedor_id' => $this->proveedor->id,
                'forma_pago' => 'transferencia',
            ])
            ->assertOk()
            ->assertJsonPath('data.al_credito', false)
            ->assertJsonPath('data.por_pagar', false);
    }

    public function test_el_repartidor_no_ve_lo_que_se_le_debe_a_nadie(): void
    {
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($repartidor, 'sanctum')
            ->getJson(route('api.v1.cuentas-por-pagar.index'))
            ->assertForbidden();
    }

    public function test_el_corte_de_caja_cerrado_no_acepta_un_pago_de_la_gaveta(): void
    {
        $this->comprar()->assertCreated();

        CorteCaja::factory()->create([
            'empresa_id' => $this->empresa->id,
            'fecha' => today(),
            'estado' => CorteCaja::ESTADO_CERRADA,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', Gasto::first()), [
                'forma_pago' => 'efectivo',
                'pagado_de_caja' => true,
            ])
            ->assertStatus(422);
    }

    public function test_la_cuenta_vencida_sale_avisada_en_el_inicio(): void
    {
        $this->comprar([
            'fecha' => today()->subDays(40)->toDateString(),
            'fecha_vencimiento' => today()->subDays(10)->toDateString(),
        ])->assertCreated();

        $alertas = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.inicio'))
            ->assertOk()
            ->json('data.alertas');

        $aviso = collect($alertas)->firstWhere('tipo', 'cuentas_vencidas');

        $this->assertNotNull($aviso, 'El inicio no avisó de la cuenta vencida.');
        $this->assertSame('Una cuenta de proveedor ya se venció', $aviso['titulo']);
        $this->assertSame('/gastos/cuentas-por-pagar', $aviso['ir_a']);
    }

    public function test_la_cuenta_que_todavia_no_vence_no_asusta_a_nadie(): void
    {
        $this->comprar()->assertCreated();

        $alertas = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.inicio'))
            ->assertOk()
            ->json('data.alertas');

        $this->assertNull(collect($alertas)->firstWhere('tipo', 'cuentas_vencidas'));
    }

    public function test_el_proveedor_recien_dado_de_alta_queda_activo(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.proveedores.store'), [
                'nombre' => 'Plásticos del Sur',
                'dias_credito' => 30,
            ])
            ->assertCreated()
            // Sin el refresh() contestaba null y salía «dado de baja».
            ->assertJsonPath('data.activo', true);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.proveedores.index'))
            ->assertOk()
            ->assertJsonFragment(['nombre' => 'Plásticos del Sur']);
    }

    public function test_la_compra_al_credito_no_baja_lo_que_quedo_en_caja(): void
    {
        $this->comprar()->assertCreated();

        $corte = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte', [
                'desde' => today()->toDateString(),
                'hasta' => today()->toDateString(),
            ]))
            ->assertOk();

        // En la ganancia sí cuenta: el gasto ya se hizo.
        $corte->assertJsonPath('gastos.total', fn ($t) => (float) $t === 450.0);
        $corte->assertJsonPath('gastos.al_credito_pendiente', fn ($t) => (float) $t === 450.0);
        // Pero el dinero sigue en la gaveta hasta que se pague.
        $corte->assertJsonPath('dinero.salio_en_gastos', fn ($t) => (float) $t === 0.0);
        $corte->assertJsonPath('dinero.quedo_en_caja', fn ($t) => (float) $t === 0.0);
    }

    public function test_al_pagarla_el_dinero_sale_de_la_caja_ese_dia(): void
    {
        $this->comprar()->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', Gasto::first()), [
                'forma_pago' => 'efectivo',
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte', [
                'desde' => today()->toDateString(),
                'hasta' => today()->toDateString(),
            ]))
            ->assertOk()
            ->assertJsonPath('dinero.salio_en_gastos', fn ($t) => (float) $t === 450.0)
            ->assertJsonPath('gastos.al_credito_pendiente', fn ($t) => (float) $t === 0.0);
    }

    public function test_se_le_abona_lo_que_hay_y_el_resto_queda_debiendo(): void
    {
        $this->comprar()->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', Gasto::first()), [
                'monto' => 200,
                'forma_pago' => 'efectivo',
            ])
            ->assertOk()
            ->assertJsonPath('data.abonado', fn ($m) => (float) $m === 200.0)
            ->assertJsonPath('data.saldo', fn ($m) => (float) $m === 250.0)
            // No se terminó de pagar: la cuenta sigue abierta.
            ->assertJsonPath('data.fecha_pago', null)
            ->assertJsonPath('data.por_pagar', true);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.cuentas-por-pagar.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            // Lo que se debe ya no es el monto de la compra.
            ->assertJsonPath('totales.por_pagar', fn ($m) => (float) $m === 250.0)
            ->assertJsonPath('por_proveedor.0.total', fn ($m) => (float) $m === 250.0);
    }

    public function test_el_ultimo_abono_cierra_la_cuenta(): void
    {
        $this->comprar()->assertCreated();
        $gasto = Gasto::first();

        foreach ([200, 250] as $monto) {
            $this->actingAs($this->admin, 'sanctum')
                ->putJson(route('api.v1.cuentas-por-pagar.pagar', $gasto), [
                    'monto' => $monto,
                    'forma_pago' => 'efectivo',
                ])
                ->assertOk();
        }

        $this->assertNotNull($gasto->fresh()->fecha_pago);

        // Y ya no se le puede abonar más.
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', $gasto), [
                'monto' => 50,
                'forma_pago' => 'efectivo',
            ])
            ->assertStatus(422);
    }

    public function test_no_se_abona_mas_de_lo_que_se_debe(): void
    {
        $this->comprar()->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', Gasto::first()), [
                'monto' => 600,
                'forma_pago' => 'efectivo',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'De esa cuenta solo se deben Q 450.00: no se le pueden abonar Q 600.00.');
    }

    public function test_el_abono_de_la_gaveta_sale_del_corte_del_dia_en_que_se_dio(): void
    {
        $this->comprar(['fecha' => today()->subWeek()->toDateString()])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', Gasto::first()), [
                'monto' => 300,
                'forma_pago' => 'efectivo',
                'pagado_de_caja' => true,
            ])
            ->assertOk();

        // Solo los Q300 que de verdad salieron hoy de la gaveta.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.caja.show'))
            ->assertOk()
            ->assertJsonPath('data.dinero.gastos', fn ($m) => (float) $m === 300.0);
    }
}
