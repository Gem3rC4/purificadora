<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Asueto;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\HoraExtra;
use App\Models\HorarioEmpleado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Los dos días que se pagan distinto: el asueto que alguien vino a
 * trabajar y las horas que se quedó de más.
 *
 * El domingo no es uno de ellos. En una purificadora se descansa entre
 * semana y se reparte el domingo, así que el domingo es un día
 * corriente: se paga su día y nada más. Eso también se prueba aquí,
 * porque es justo lo que alguien podría «arreglar» por error.
 */
class AsuetoYHoraExtraTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Empleado $juan;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::parse('2026-06-30 10:00:00'));

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $this->juan = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Juan López',
            // Q 3,000 al mes son Q 100 el día y Q 12.50 la hora.
            'salario_base' => 3000,
            'comision_por_garrafon' => 0,
            'fecha_ingreso' => '2025-01-01',
        ]);

        $this->ponerHorario([1, 2, 3, 4, 5, 6]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    /**
     * @param  list<int>  $dias
     */
    private function ponerHorario(array $dias, ?Empleado $empleado = null): void
    {
        $empleado ??= $this->juan;

        // Sin scope de empresa: aquí no hay sesión abierta todavía.
        HorarioEmpleado::withoutGlobalScopes()->where('empleado_id', $empleado->id)->delete();

        foreach (range(1, 7) as $dia) {
            HorarioEmpleado::create([
                'empresa_id' => $this->empresa->id,
                'empleado_id' => $empleado->id,
                'dia' => $dia,
                'trabaja' => in_array($dia, $dias, true),
                'hora_entrada' => in_array($dia, $dias, true) ? '07:00' : null,
                'hora_salida' => in_array($dia, $dias, true) ? '17:00' : null,
            ]);
        }
    }

    private function asueto(string $fecha, string $nombre = 'Feria del pueblo', float $recargo = 2.0): Asueto
    {
        return Asueto::create([
            'empresa_id' => $this->empresa->id,
            'fecha' => $fecha,
            'nombre' => $nombre,
            'recargo' => $recargo,
        ]);
    }

    private function planillaDeJunio(): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index', [
                'desde' => '2026-06-01',
                'hasta' => '2026-06-30',
            ]));
    }

    public function test_los_asuetos_de_ley_se_traen_de_un_jalon(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asuetos.de-guatemala'), ['anio' => 2026])
            ->assertCreated()
            ->assertJsonPath('agregados', 12)
            ->assertJsonCount(12, 'data');

        $this->assertDatabaseHas('asuetos', [
            'empresa_id' => $this->empresa->id,
            'fecha' => '2026-09-15',
            'nombre' => 'Día de la Independencia',
        ]);
    }

    public function test_los_dias_de_semana_santa_se_calculan_con_la_pascua(): void
    {
        // La Pascua de 2026 cae el 5 de abril.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asuetos.de-guatemala'), ['anio' => 2026])
            ->assertCreated();

        $this->assertDatabaseHas('asuetos', ['fecha' => '2026-04-02', 'nombre' => 'Jueves Santo']);
        $this->assertDatabaseHas('asuetos', ['fecha' => '2026-04-03', 'nombre' => 'Viernes Santo']);
        $this->assertDatabaseHas('asuetos', ['fecha' => '2026-04-04', 'nombre' => 'Sábado de Gloria']);
    }

    public function test_traerlos_dos_veces_no_los_duplica_ni_pisa_lo_que_se_cambio(): void
    {
        $this->asueto('2026-09-15', 'Independencia', 1.0);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asuetos.de-guatemala'), ['anio' => 2026])
            ->assertCreated()
            // Los once que faltaban: el 15 de septiembre ya estaba.
            ->assertJsonPath('agregados', 11);

        $this->assertDatabaseCount('asuetos', 12);

        // Lo que el dueño ya había arreglado no se toca.
        $this->assertDatabaseHas('asuetos', [
            'fecha' => '2026-09-15',
            'nombre' => 'Independencia',
            'recargo' => 1.00,
        ]);
    }

    public function test_no_se_puede_poner_dos_veces_el_mismo_dia(): void
    {
        $this->asueto('2026-06-15');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asuetos.store'), [
                'fecha' => '2026-06-15',
                'nombre' => 'Otra cosa',
            ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El 15/06/2026 ya está en el calendario.');
    }

    public function test_el_asueto_de_otra_purificadora_no_se_ve(): void
    {
        $otra = Empresa::factory()->create();

        Asueto::create([
            'empresa_id' => $otra->id,
            'fecha' => '2026-06-15',
            'nombre' => 'Feria de la otra',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.asuetos.index', ['anio' => 2026]))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_el_repartidor_no_entra_al_calendario(): void
    {
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($repartidor, 'sanctum')
            ->getJson(route('api.v1.asuetos.index'))
            ->assertForbidden();
    }

    public function test_no_se_puede_decir_que_trabajo_un_asueto_que_no_existe(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asistencias.store'), [
                'empleado_id' => $this->juan->id,
                'desde' => '2026-06-15',
                'estado' => Asistencia::ASUETO_TRABAJADO,
            ])
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                'El 15/06/2026 no es asueto: agréguelo primero al calendario.',
            );
    }

    public function test_el_asueto_que_nadie_trabaja_se_paga_igual(): void
    {
        // Lunes 15 de junio.
        $this->asueto('2026-06-15');

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.dias.no_pagados', 0)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 3000.0)
            ->assertJsonPath('data.0.recargos', fn ($m) => (float) $m === 0.0)
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 3000.0)
            // Y ya no se le cuenta como día que le tocaba venir: la
            // purificadora estaba cerrada.
            ->assertJsonPath('data.0.dias.dias_de_asueto', 1)
            ->assertJsonPath('data.0.dias.dias_de_trabajo', 25);
    }

    public function test_el_asueto_trabajado_paga_el_recargo_aparte(): void
    {
        $this->asueto('2026-06-15', 'Feria del pueblo', 2.0);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asistencias.store'), [
                'empleado_id' => $this->juan->id,
                'desde' => '2026-06-15',
                'estado' => Asistencia::ASUETO_TRABAJADO,
            ])
            ->assertCreated()
            ->assertJsonPath('data.0.texto', 'Trabajó el asueto')
            ->assertJsonPath('data.0.se_paga', true);

        $this->planillaDeJunio()
            ->assertOk()
            // El día ya venía en el sueldo del mes; aparte se le agrega
            // un día más, que es lo que vale el recargo doble.
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 3000.0)
            ->assertJsonPath('data.0.asuetos.dias', 1)
            ->assertJsonPath('data.0.asuetos.detalle.0.nombre', 'Feria del pueblo')
            ->assertJsonPath('data.0.asuetos.detalle.0.monto', fn ($m) => (float) $m === 100.0)
            ->assertJsonPath('data.0.recargos', fn ($m) => (float) $m === 100.0)
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 3100.0)
            ->assertJsonPath('totales.recargos', fn ($m) => (float) $m === 100.0)
            ->assertJsonPath('totales.asuetos_trabajados', 1);
    }

    public function test_el_asueto_que_se_paga_corriente_no_agrega_nada(): void
    {
        $this->asueto('2026-06-15', 'Día de la empresa', 1.0);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asistencias.store'), [
                'empleado_id' => $this->juan->id,
                'desde' => '2026-06-15',
                'estado' => Asistencia::ASUETO_TRABAJADO,
            ])
            ->assertCreated();

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.asuetos.dias', 1)
            ->assertJsonPath('data.0.recargos', fn ($m) => (float) $m === 0.0)
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 3000.0);
    }

    public function test_el_asueto_se_marca_aunque_caiga_en_su_dia_de_descanso(): void
    {
        // Descansa el miércoles y reparte el domingo.
        $this->ponerHorario([1, 2, 4, 5, 6, 7]);

        // Miércoles 17 de junio.
        $this->asueto('2026-06-17');

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asistencias.store'), [
                'empleado_id' => $this->juan->id,
                'desde' => '2026-06-17',
                'estado' => Asistencia::ASUETO_TRABAJADO,
            ])
            ->assertCreated()
            ->assertJsonCount(1, 'data');

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.recargos', fn ($m) => (float) $m === 100.0);
    }

    public function test_el_domingo_trabajado_es_un_dia_corriente(): void
    {
        /*
         * Lo que el dueño dijo: aquí se descansa entre semana y se
         * reparte el domingo, así que el domingo no es día doble ni
         * lleva bonificación. Si algún día esta prueba falla, es que
         * alguien le agregó un recargo que nadie pidió.
         */
        $this->ponerHorario([1, 2, 4, 5, 6, 7]);

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.recargos', fn ($m) => (float) $m === 0.0)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 3000.0)
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 3000.0);
    }

    public function test_las_horas_extra_se_pagan_sobre_la_jornada_de_ocho_horas(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.horas-extra.store'), [
                'empleado_id' => $this->juan->id,
                'fecha' => '2026-06-10',
                'horas' => 2,
                'recargo' => 1.5,
                'motivo' => 'La ruta regresó tarde',
            ])
            ->assertCreated()
            // Q 100 el día entre 8 horas son Q 12.50 la hora; dos horas
            // a hora y media son Q 37.50.
            ->assertJsonPath('data.monto', fn ($m) => (float) $m === 37.5);

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.horas_extra.horas', fn ($h) => (float) $h === 2.0)
            ->assertJsonPath('data.0.horas_extra.monto', fn ($m) => (float) $m === 37.5)
            ->assertJsonPath('data.0.horas_extra.detalle.0.motivo', 'La ruta regresó tarde')
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 3037.5)
            ->assertJsonPath('totales.horas_extra', fn ($h) => (float) $h === 2.0);
    }

    public function test_no_se_pueden_anotar_horas_de_un_dia_que_no_ha_pasado(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.horas-extra.store'), [
                'empleado_id' => $this->juan->id,
                'fecha' => '2026-07-05',
                'horas' => 2,
            ])
            ->assertStatus(422)
            ->assertJsonPath(
                'errors.fecha.0',
                'No se pueden anotar horas extra de un día que no ha pasado.',
            );
    }

    public function test_entre_todas_las_horas_de_un_dia_no_pasan_de_doce(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.horas-extra.store'), [
                'empleado_id' => $this->juan->id,
                'fecha' => '2026-06-10',
                'horas' => 10,
            ])
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.horas-extra.store'), [
                'empleado_id' => $this->juan->id,
                'fecha' => '2026-06-10',
                'horas' => 4,
            ])
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                'El 10/06/2026 ya tiene 10 horas extra anotadas: entre todas no pueden pasar de 12.',
            );
    }

    public function test_las_horas_de_antes_de_entrar_no_se_pueden_anotar(): void
    {
        $nuevo = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Pedro Ramos',
            'salario_base' => 3000,
            'fecha_ingreso' => '2026-06-20',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.horas-extra.store'), [
                'empleado_id' => $nuevo->id,
                'fecha' => '2026-06-10',
                'horas' => 2,
            ])
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                '«Pedro Ramos» entró el 20/06/2026: no se le pueden anotar horas de antes.',
            );
    }

    public function test_las_horas_anotadas_por_error_se_quitan(): void
    {
        $hora = HoraExtra::create([
            'empresa_id' => $this->empresa->id,
            'empleado_id' => $this->juan->id,
            'fecha' => '2026-06-10',
            'horas' => 3,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.horas-extra.destroy', $hora))
            ->assertNoContent();

        $this->assertDatabaseCount('horas_extra', 0);

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 3000.0);
    }

    public function test_la_asistencia_enseña_los_asuetos_del_mes(): void
    {
        $this->asueto('2026-06-15', 'Feria del pueblo');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.asistencias.index', [
                'desde' => '2026-06-01',
                'hasta' => '2026-06-30',
            ]))
            ->assertOk()
            ->assertJsonPath('asuetos.0.fecha', '2026-06-15')
            ->assertJsonPath('asuetos.0.nombre', 'Feria del pueblo')
            ->assertJsonPath('data.0.asuetos_trabajados', 0);
    }

    public function test_el_asueto_dado_de_baja_no_cuenta(): void
    {
        $asueto = $this->asueto('2026-06-15');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.asuetos.update', $asueto), [
                'fecha' => '2026-06-15',
                'nombre' => 'Feria del pueblo',
                'activo' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.activo', false)
            // Lo que no se mandó se queda como estaba.
            ->assertJsonPath('data.recargo', fn ($r) => (float) $r === 2.0);

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.dias.dias_de_asueto', 0)
            ->assertJsonPath('data.0.dias.dias_de_trabajo', 26);
    }
}
