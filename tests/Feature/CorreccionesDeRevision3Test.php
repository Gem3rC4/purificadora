<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\Scopes\EmpresaScope;
use App\Models\User;
use App\Services\Rutas\RecalcularJornada;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Detalles menores de la revisión: respuestas del alta, carrera de uuid en
 * gastos, el filtro multiempresa fuera de una petición y qué puede leer un
 * repartidor.
 */
class CorreccionesDeRevision3Test extends TestCase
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

    // ---------------------------------------------------------------
    // El alta devuelve lo mismo que la consulta
    // ---------------------------------------------------------------

    public function test_el_alta_de_un_cliente_devuelve_los_valores_por_defecto(): void
    {
        $creado = $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), [
                'nombre' => 'Familia Morales',
                'tipo' => 'casa',
            ])
            ->assertCreated()
            ->assertJsonPath('data.credito.saldo', '0.00')
            ->assertJsonPath('data.credito.limite', '0.00')
            ->assertJsonPath('data.garrafones_prestados', 0)
            ->json('data');

        // Lo que devuelve el alta y lo que devuelve la consulta coinciden.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.show', $creado['id']))
            ->assertJsonPath('data.credito.saldo', $creado['credito']['saldo'])
            ->assertJsonPath('data.garrafones_prestados', $creado['garrafones_prestados']);
    }

    public function test_el_alta_de_un_producto_devuelve_la_existencia_en_cero(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.productos.store'), [
                'nombre' => 'Garrafón 5 galones',
                'tipo' => Producto::TIPO_GARRAFON,
                'precio_base' => 15,
            ])
            ->assertCreated()
            ->assertJsonPath('data.existencia', '0.00')
            ->assertJsonPath('data.activo', true);
    }

    // ---------------------------------------------------------------
    // El gasto reenviado no se duplica
    // ---------------------------------------------------------------

    public function test_reenviar_el_mismo_gasto_no_lo_duplica(): void
    {
        $categoria = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Combustible',
            'es_de_ruta' => true,
        ]);

        $cuerpo = [
            'uuid' => (string) Str::uuid(),
            'categoria_gasto_id' => $categoria->id,
            'descripcion' => 'Diésel',
            'monto' => 200,
        ];

        $primero = $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), $cuerpo)
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), $cuerpo)
            ->assertOk()
            ->assertJsonPath('data.id', $primero->json('data.id'));

        $this->assertDatabaseCount('gastos', 1);
    }

    // ---------------------------------------------------------------
    // El filtro multiempresa fuera de una petición
    // ---------------------------------------------------------------

    public function test_sin_contexto_de_empresa_no_se_ve_nada(): void
    {
        Cliente::factory()->count(3)->create(['empresa_id' => $this->empresa->id]);

        // Es lo que vería un trabajo en cola que no declare su empresa.
        $this->assertSame(0, Cliente::count());
    }

    public function test_declarando_la_empresa_si_se_ve_lo_suyo(): void
    {
        Cliente::factory()->count(3)->create(['empresa_id' => $this->empresa->id]);
        Cliente::factory()->count(2)->create();

        $vistos = EmpresaScope::paraEmpresa(
            $this->empresa->id,
            fn () => Cliente::count(),
        );

        $this->assertSame(3, $vistos);
    }

    public function test_sin_filtro_se_ve_todo_a_proposito(): void
    {
        Cliente::factory()->count(3)->create(['empresa_id' => $this->empresa->id]);
        Cliente::factory()->count(2)->create();

        $this->assertSame(5, EmpresaScope::sinFiltro(fn () => Cliente::count()));
    }

    public function test_el_cuadre_se_calcula_igual_sin_sesion(): void
    {
        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();
        $categoria = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Combustible',
            'es_de_ruta' => true,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.gastos.store'), [
                'categoria_gasto_id' => $categoria->id,
                'descripcion' => 'Diésel',
                'monto' => 50,
                'jornada_ruta_id' => $jornada->id,
                'con_comprobante' => true,
                'numero_comprobante' => 'F-1',
            ])->assertCreated();

        $this->assertSame('50.00', $jornada->fresh()->monto_gastos);

        // Fuera de la petición, como lo haría un comando o un job.
        auth()->forgetUser();
        app(RecalcularJornada::class)($jornada);

        $this->assertSame('50.00', $jornada->fresh()->monto_gastos);
    }

    // ---------------------------------------------------------------
    // Qué puede leer un repartidor
    // ---------------------------------------------------------------

    /** @return array{0: User, 1: JornadaRuta} */
    private function repartidorConRuta(string $nombre): array
    {
        $empleado = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => $nombre,
        ]);

        $usuario = User::factory()->repartidor()->deEmpresa($this->empresa)->create([
            'name' => $nombre,
        ]);

        $empleado->update(['user_id' => $usuario->id]);

        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create([
            'repartidor_id' => $empleado->id,
        ]);

        return [$usuario, $jornada];
    }

    public function test_el_repartidor_solo_lista_sus_propias_rutas(): void
    {
        [$pedro, $rutaDePedro] = $this->repartidorConRuta('Pedro Hernández');
        [, $rutaDeMario] = $this->repartidorConRuta('Mario García');

        $this->actingAs($pedro, 'sanctum')
            ->getJson(route('api.v1.jornadas.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $rutaDePedro->id);

        unset($rutaDeMario);
    }

    public function test_el_repartidor_no_abre_el_cuadre_de_otro(): void
    {
        [$pedro] = $this->repartidorConRuta('Pedro Hernández');
        [, $rutaDeMario] = $this->repartidorConRuta('Mario García');

        $this->actingAs($pedro, 'sanctum')
            ->getJson(route('api.v1.jornadas.show', $rutaDeMario))
            ->assertUnprocessable();
    }

    public function test_la_oficina_sigue_viendo_todas_las_rutas(): void
    {
        $this->repartidorConRuta('Pedro Hernández');
        $this->repartidorConRuta('Mario García');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.jornadas.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    // ---------------------------------------------------------------
    // El superadministrador trabaja en varias purificadoras
    // ---------------------------------------------------------------

    public function test_el_superadmin_elige_en_que_purificadora_trabaja(): void
    {
        $otra = Empresa::factory()->create(['nombre' => 'Purificadora El Manantial']);

        Cliente::factory()->count(3)->create(['empresa_id' => $this->empresa->id]);
        Cliente::factory()->count(2)->create(['empresa_id' => $otra->id]);

        $super = User::factory()->superadmin()->create();

        $this->actingAs($super, 'sanctum')
            ->withHeader('X-Empresa', (string) $this->empresa->id)
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->actingAs($super, 'sanctum')
            ->withHeader('X-Empresa', (string) $otra->id)
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_el_superadmin_sin_elegir_purificadora_no_ve_datos(): void
    {
        Cliente::factory()->count(3)->create(['empresa_id' => $this->empresa->id]);

        $super = User::factory()->superadmin()->create();

        $this->actingAs($super, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_el_superadmin_lista_las_purificadoras(): void
    {
        Empresa::factory()->create(['nombre' => 'Purificadora El Manantial']);

        $super = User::factory()->superadmin()->create();

        $this->actingAs($super, 'sanctum')
            ->getJson(route('api.v1.empresas.index'))
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_un_dueno_no_puede_asomarse_a_otra_purificadora(): void
    {
        $otra = Empresa::factory()->create();
        Cliente::factory()->count(2)->create(['empresa_id' => $otra->id]);
        Cliente::factory()->create(['empresa_id' => $this->empresa->id]);

        // Manda la cabecera a ver si cuela: a él no se le aplica.
        $this->actingAs($this->admin, 'sanctum')
            ->withHeader('X-Empresa', (string) $otra->id)
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.empresas.index'))
            ->assertForbidden();
    }

    public function test_el_ayudante_tambien_ve_la_ruta_en_la_que_va(): void
    {
        [, $jornada] = $this->repartidorConRuta('Pedro Hernández');
        [$mario] = $this->repartidorConRuta('Mario García');

        $empleadoDeMario = Empleado::withoutGlobalScopes()
            ->where('user_id', $mario->id)
            ->firstOrFail();

        $jornada->update(['ayudante_id' => $empleadoDeMario->id]);

        $this->actingAs($mario, 'sanctum')
            ->getJson(route('api.v1.jornadas.show', $jornada))
            ->assertOk()
            ->assertJsonPath('data.id', $jornada->id);
    }
}
