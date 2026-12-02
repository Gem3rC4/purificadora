<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Ruta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogosRutaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
    }

    public function test_se_crea_una_ruta_con_su_repartidor_habitual(): void
    {
        $pedro = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Pedro Hernández',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.rutas.store'), [
                'nombre' => 'Ruta 2 · Barberena',
                'repartidor_id' => $pedro->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'Ruta 2 · Barberena')
            ->assertJsonPath('data.repartidor.nombre', 'Pedro Hernández');
    }

    public function test_no_se_repite_el_nombre_de_una_ruta(): void
    {
        Ruta::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Ruta 1']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.rutas.store'), ['nombre' => 'Ruta 1'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nombre');
    }

    public function test_no_se_elimina_una_ruta_con_historial(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.rutas.destroy', $jornada->ruta_id))
            ->assertUnprocessable();

        $this->assertDatabaseHas('rutas', ['id' => $jornada->ruta_id, 'deleted_at' => null]);
    }

    public function test_se_listan_los_repartidores_para_asignar_la_ruta(): void
    {
        Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Mario García',
            'puesto' => 'repartidor',
        ]);
        Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Ana en planta',
            'puesto' => 'operador_planta',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.empleados.index', ['puesto' => 'repartidor']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Mario García');
    }

    public function test_el_sueldo_solo_lo_ve_el_dueno(): void
    {
        Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'salario_base' => 3000,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.empleados.index'))
            ->assertJsonPath('data.0.salario_base', '3000.00');

        $operador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($operador, 'sanctum')
            ->getJson(route('api.v1.empleados.index'))
            ->assertOk()
            ->assertJsonMissingPath('data.0.salario_base')
            ->assertJsonMissingPath('data.0.dpi');
    }

    public function test_no_se_elimina_un_empleado_que_ya_salio_a_ruta(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.empleados.destroy', $jornada->repartidor_id))
            ->assertUnprocessable();
    }

    public function test_el_repartidor_consulta_las_rutas_pero_no_las_edita(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($repartidor, 'sanctum')
            ->getJson(route('api.v1.rutas.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($repartidor, 'sanctum')
            ->putJson(route('api.v1.rutas.update', $ruta), ['nombre' => 'La mía'])
            ->assertForbidden();
    }

    public function test_no_se_ven_las_rutas_de_otra_purificadora(): void
    {
        Ruta::factory()->create(['empresa_id' => $this->empresa->id]);
        Ruta::factory()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.rutas.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }
}
