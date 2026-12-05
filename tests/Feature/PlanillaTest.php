<?php

namespace Tests\Feature;

use App\Models\DescuentoEmpleado;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lo que hay que pagarle a cada quien.
 *
 * El sueldo y la comisión estaban guardados y los faltantes se anotaban
 * solos, pero el día de pago había que sacarlo todo a mano.
 */
class PlanillaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Empleado $juan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $this->juan = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Juan López',
            'salario_base' => 3000,
            'comision_por_garrafon' => 0.50,
        ]);
    }

    /**
     * El mes entero, que es cuando el sueldo entra completo. A media
     * quincena la planilla paga los días que van, no el mes.
     *
     * @return array<string, string>
     */
    private function mesCompleto(): array
    {
        return [
            'desde' => today()->startOfMonth()->toDateString(),
            'hasta' => today()->endOfMonth()->toDateString(),
        ];
    }

    public function test_la_comision_sale_de_los_garrafones_que_entrego(): void
    {
        JornadaRuta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'repartidor_id' => $this->juan->id,
            'fecha' => today(),
            'garrafones_vendidos_contado' => 60,
            'garrafones_vendidos_credito' => 20,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index', $this->mesCompleto()))
            ->assertOk()
            ->assertJsonPath('data.0.garrafones_entregados', 80)
            ->assertJsonPath('data.0.comision', fn ($m) => (float) $m === 40.0)
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 3040.0);
    }

    public function test_una_jornada_anulada_no_le_paga_comision_a_nadie(): void
    {
        JornadaRuta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'repartidor_id' => $this->juan->id,
            'fecha' => today(),
            'estado' => JornadaRuta::ESTADO_ANULADA,
            'garrafones_vendidos_contado' => 60,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index'))
            ->assertOk()
            ->assertJsonPath('data.0.comision', fn ($m) => (float) $m === 0.0);
    }

    public function test_el_faltante_del_cuadre_se_le_descuenta(): void
    {
        DescuentoEmpleado::create([
            'empresa_id' => $this->empresa->id,
            'empleado_id' => $this->juan->id,
            'fecha' => today(),
            'tipo' => DescuentoEmpleado::TIPO_FALTANTE,
            'concepto' => 'Faltante del cuadre',
            'monto' => 100,
            'estado' => 'pendiente',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index', $this->mesCompleto()))
            ->assertOk()
            ->assertJsonPath('data.0.descuentos', fn ($m) => (float) $m === 100.0)
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 2900.0);
    }

    public function test_un_descuento_ya_cobrado_no_se_le_vuelve_a_quitar(): void
    {
        $descuento = DescuentoEmpleado::create([
            'empresa_id' => $this->empresa->id,
            'empleado_id' => $this->juan->id,
            'fecha' => today(),
            'tipo' => 'adelanto',
            'concepto' => 'Adelanto de quincena',
            'monto' => 500,
            'estado' => 'pendiente',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.planilla.descuentos.update', $descuento), ['estado' => 'aplicado'])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index'))
            ->assertOk()
            ->assertJsonPath('data.0.descuentos', fn ($m) => (float) $m === 0.0);
    }

    public function test_perdonar_un_descuento_pide_el_motivo(): void
    {
        $descuento = DescuentoEmpleado::create([
            'empresa_id' => $this->empresa->id,
            'empleado_id' => $this->juan->id,
            'fecha' => today(),
            'tipo' => 'adelanto',
            'concepto' => 'Adelanto',
            'monto' => 500,
            'estado' => 'pendiente',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.planilla.descuentos.update', $descuento), ['estado' => 'perdonado'])
            ->assertStatus(422);
    }

    public function test_se_anota_un_adelanto_a_mano(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.planilla.descuentos.store'), [
                'empleado_id' => $this->juan->id,
                'concepto' => 'Adelanto de quincena',
                'monto' => 250,
                'tipo' => 'adelanto',
            ])
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index'))
            ->assertOk()
            ->assertJsonPath('data.0.descuentos', fn ($m) => (float) $m === 250.0);
    }

    public function test_el_mostrador_no_ve_los_sueldos(): void
    {
        $mostrador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($mostrador, 'sanctum')
            ->getJson(route('api.v1.planilla.index'))
            ->assertForbidden();
    }

    public function test_no_se_ve_la_gente_de_otra_purificadora(): void
    {
        $otra = Empresa::factory()->create();
        Empleado::factory()->create(['empresa_id' => $otra->id, 'nombre' => 'Ajeno']);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.empleado.nombre', 'Juan López');
    }
}
