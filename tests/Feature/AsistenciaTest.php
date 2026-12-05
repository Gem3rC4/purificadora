<?php

namespace Tests\Feature;

use App\Models\Asistencia;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\HorarioEmpleado;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * Quién vino a trabajar, y qué le toca cobrar por eso.
 *
 * La planilla sumaba el sueldo completo aunque el empleado hubiera
 * faltado o hubiera entrado a mitad de mes. Lo que se prueba aquí no
 * es una pantalla: es que el número del día de pago esté bien.
 */
class AsistenciaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Empleado $juan;

    protected function setUp(): void
    {
        parent::setUp();

        // Un mes cualquiera, para que las pruebas no dependan de en qué
        // día del mes se corran.
        Carbon::setTestNow(Carbon::parse('2026-06-30 10:00:00'));

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $this->juan = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Juan López',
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

        $empleado->unsetRelation('horario');
    }

    private function marcar(array $datos): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asistencias.store'), [
                'empleado_id' => $this->juan->id,
                ...$datos,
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

    public function test_el_mes_completo_sin_faltas_paga_el_sueldo_entero(): void
    {
        $this->planillaDeJunio()
            ->assertOk()
            // Junio tiene 30 días, pero da igual: el mes vale 30 siempre.
            ->assertJsonPath('data.0.dias.dias', 30)
            ->assertJsonPath('data.0.dias.no_pagados', 0)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 3000.0)
            ->assertJsonPath('data.0.a_pagar', fn ($m) => (float) $m === 3000.0);
    }

    public function test_febrero_completo_se_paga_igual_que_junio(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.planilla.index', [
                'desde' => '2026-02-01',
                'hasta' => '2026-02-28',
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.dias.dias', 30)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 3000.0);
    }

    public function test_una_falta_sin_justificar_le_quita_un_dia_de_sueldo(): void
    {
        // Jueves 4 de junio de 2026.
        $this->marcar(['desde' => '2026-06-04', 'estado' => Asistencia::FALTA])
            ->assertCreated();

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.dias.no_pagados', 1)
            ->assertJsonPath('data.0.faltas.total', 1)
            ->assertJsonPath('data.0.faltas.justificadas', 0)
            ->assertJsonPath('data.0.salario_diario', fn ($m) => (float) $m === 100.0)
            ->assertJsonPath('data.0.descontado_por_faltas', fn ($m) => (float) $m === 100.0)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 2900.0);
    }

    public function test_la_falta_justificada_se_anota_y_por_omision_tambien_se_descuenta(): void
    {
        $this->marcar([
            'desde' => '2026-06-04',
            'estado' => Asistencia::FALTA,
            'justificada' => true,
            'motivo' => 'Se le enfermó el niño',
        ])->assertCreated();

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.faltas.justificadas', 1)
            ->assertJsonPath('data.0.dias.no_pagados', 1)
            ->assertJsonPath('data.0.dias_marcados.0.motivo', 'Se le enfermó el niño');
    }

    public function test_la_falta_justificada_se_le_puede_pagar_igual(): void
    {
        $this->marcar([
            'desde' => '2026-06-04',
            'estado' => Asistencia::FALTA,
            'justificada' => true,
            'motivo' => 'Se le murió la mamá',
            'se_paga' => true,
        ])->assertCreated();

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.faltas.justificadas', 1)
            ->assertJsonPath('data.0.dias.no_pagados', 0)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 3000.0);
    }

    public function test_no_se_justifica_una_falta_sin_decir_por_que(): void
    {
        $this->marcar([
            'desde' => '2026-06-04',
            'estado' => Asistencia::FALTA,
            'justificada' => true,
        ])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Para dar por justificada una falta hay que escribir el motivo.');
    }

    public function test_las_vacaciones_se_pagan(): void
    {
        // Del lunes 8 al sábado 13: seis días de trabajo.
        $this->marcar([
            'desde' => '2026-06-08',
            'hasta' => '2026-06-13',
            'estado' => Asistencia::VACACIONES,
        ])->assertCreated();

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.dias.no_pagados', 0)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 3000.0);
    }

    public function test_la_suspension_del_igss_no_la_paga_la_purificadora(): void
    {
        // Lunes 8 a miércoles 10.
        $this->marcar([
            'desde' => '2026-06-08',
            'hasta' => '2026-06-10',
            'estado' => Asistencia::SUSPENSION,
            'motivo' => 'Suspendido por el IGSS',
        ])->assertCreated();

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.dias.no_pagados', 3)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 2700.0);
    }

    public function test_el_que_descansa_el_miercoles_y_trabaja_el_domingo(): void
    {
        $this->ponerHorario([1, 2, 4, 5, 6, 7]);

        // Miércoles 3: ese día descansa, no hay nada que marcar.
        $this->marcar(['desde' => '2026-06-03', 'estado' => Asistencia::FALTA])
            ->assertStatus(422);

        // Domingo 7: ese sí es día de trabajo para él.
        $this->marcar(['desde' => '2026-06-07', 'estado' => Asistencia::FALTA])
            ->assertCreated();

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.dias.no_pagados', 1)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 2900.0);
    }

    public function test_marcar_un_bloque_salta_los_dias_de_descanso(): void
    {
        // Del viernes 5 al lunes 8: el domingo 7 descansa.
        $this->marcar([
            'desde' => '2026-06-05',
            'hasta' => '2026-06-08',
            'estado' => Asistencia::VACACIONES,
        ])
            ->assertCreated()
            ->assertJsonCount(3, 'data');

        $this->assertSame(0, Asistencia::whereDate('fecha', '2026-06-07')->count());
    }

    public function test_al_que_entro_a_mitad_de_mes_se_le_pagan_sus_dias(): void
    {
        $this->juan->update(['fecha_ingreso' => '2026-06-16']);

        $this->planillaDeJunio()
            ->assertOk()
            // Del 16 al 30: quince días.
            ->assertJsonPath('data.0.dias.dias', 15)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 1500.0);
    }

    public function test_al_que_se_fue_no_se_le_paga_despues_de_irse(): void
    {
        $this->juan->update(['fecha_baja' => '2026-06-10']);

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.dias.dias', 10)
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 1000.0);
    }

    public function test_no_se_le_marca_nada_de_antes_de_que_entrara(): void
    {
        $this->juan->update(['fecha_ingreso' => '2026-06-16']);

        $this->marcar(['desde' => '2026-06-04', 'estado' => Asistencia::FALTA])
            ->assertStatus(422)
            ->assertJsonPath(
                'message',
                '«Juan López» entró el 16/06/2026: no se le puede marcar nada de antes.',
            );
    }

    public function test_marcar_dos_veces_el_mismo_dia_lo_corrige_en_vez_de_duplicarlo(): void
    {
        $this->marcar(['desde' => '2026-06-04', 'estado' => Asistencia::FALTA])->assertCreated();

        $this->marcar([
            'desde' => '2026-06-04',
            'estado' => Asistencia::PERMISO,
            'motivo' => 'Fue al IGSS',
            'se_paga' => true,
        ])->assertCreated();

        $this->assertSame(1, Asistencia::count());
        $this->assertSame(Asistencia::PERMISO, Asistencia::first()->estado);
    }

    public function test_se_puede_borrar_una_marca_puesta_por_error(): void
    {
        $this->marcar(['desde' => '2026-06-04', 'estado' => Asistencia::FALTA])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.asistencias.destroy', Asistencia::first()))
            ->assertNoContent();

        $this->planillaDeJunio()
            ->assertOk()
            ->assertJsonPath('data.0.sueldo', fn ($m) => (float) $m === 3000.0);
    }

    public function test_el_listado_de_asistencia_resume_el_mes(): void
    {
        $this->marcar(['desde' => '2026-06-04', 'estado' => Asistencia::FALTA])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.asistencias.index', ['desde' => '2026-06-01', 'hasta' => '2026-06-30']))
            ->assertOk()
            ->assertJsonPath('data.0.faltas', 1)
            ->assertJsonPath('data.0.dias.dias_de_trabajo', 26)
            ->assertJsonPath('data.0.marcas.0.fecha', '2026-06-04')
            ->assertJsonPath('data.0.marcas.0.texto', 'Faltó');
    }

    public function test_el_mostrador_no_anda_marcando_asistencias(): void
    {
        $mostrador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($mostrador, 'sanctum')
            ->getJson(route('api.v1.asistencias.index'))
            ->assertForbidden();

        $this->actingAs($mostrador, 'sanctum')
            ->postJson(route('api.v1.asistencias.store'), [
                'empleado_id' => $this->juan->id,
                'desde' => '2026-06-04',
                'estado' => Asistencia::FALTA,
            ])
            ->assertForbidden();
    }

    public function test_el_horario_se_guarda_y_se_lee(): void
    {
        $dias = collect(range(1, 7))->map(fn (int $dia) => [
            'dia' => $dia,
            'trabaja' => $dia <= 5,
            'hora_entrada' => $dia <= 5 ? '08:00' : null,
            'hora_salida' => $dia <= 5 ? '16:00' : null,
        ])->all();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.empleados.horario.guardar', $this->juan), ['dias' => $dias])
            ->assertOk()
            ->assertJsonPath('data.dias.0.en_palabras', '08:00 a 16:00')
            ->assertJsonPath('data.dias.5.trabaja', false)
            ->assertJsonPath('data.dias.5.en_palabras', 'Descansa');

        // Y ahora el sábado es descanso: ya no se le puede marcar falta.
        $this->marcar(['desde' => '2026-06-06', 'estado' => Asistencia::FALTA])
            ->assertStatus(422);
    }

    public function test_un_horario_sin_ningun_dia_de_trabajo_no_se_guarda(): void
    {
        $dias = collect(range(1, 7))->map(fn (int $dia) => [
            'dia' => $dia,
            'trabaja' => false,
            'hora_entrada' => null,
            'hora_salida' => null,
        ])->all();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.empleados.horario.guardar', $this->juan), ['dias' => $dias])
            ->assertStatus(422)
            ->assertJsonPath('message', 'Alguna vez tiene que trabajar: marque al menos un día.');
    }

    public function test_el_horario_no_deja_salir_antes_de_entrar(): void
    {
        $dias = collect(range(1, 7))->map(fn (int $dia) => [
            'dia' => $dia,
            'trabaja' => $dia === 1,
            'hora_entrada' => $dia === 1 ? '17:00' : null,
            'hora_salida' => $dia === 1 ? '07:00' : null,
        ])->all();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.empleados.horario.guardar', $this->juan), ['dias' => $dias])
            ->assertStatus(422)
            ->assertJsonPath('message', 'El lunes sale antes de entrar.');
    }

    public function test_no_se_marca_la_asistencia_de_otra_purificadora(): void
    {
        $ajeno = Empleado::factory()->create(['empresa_id' => Empresa::factory()->create()->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.asistencias.store'), [
                'empleado_id' => $ajeno->id,
                'desde' => '2026-06-04',
                'estado' => Asistencia::FALTA,
            ])
            ->assertStatus(422);
    }
}
