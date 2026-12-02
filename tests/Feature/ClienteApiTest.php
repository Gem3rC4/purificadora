<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClienteApiTest extends TestCase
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

    private function cliente(array $atributos = []): Cliente
    {
        return Cliente::factory()->create([...$atributos, 'empresa_id' => $this->empresa->id]);
    }

    public function test_se_puede_crear_un_cliente(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), [
                'nombre' => 'Tienda Doña Rosa',
                'tipo' => 'tienda',
                'telefono' => '5555-1234',
                'direccion' => 'Barrio El Centro',
                'ruta_id' => $ruta->id,
                'permite_credito' => true,
                'limite_credito' => 1500,
                'dias_credito' => 15,
            ])
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'Tienda Doña Rosa')
            ->assertJsonPath('data.credito.permite', true)
            ->assertJsonPath('data.ruta.id', $ruta->id);
    }

    public function test_el_nombre_es_obligatorio(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), ['tipo' => 'casa'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('nombre');
    }

    public function test_no_se_admite_una_ruta_de_otra_purificadora(): void
    {
        $rutaAjena = Ruta::factory()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), [
                'nombre' => 'Cliente nuevo',
                'tipo' => 'casa',
                'ruta_id' => $rutaAjena->id,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ruta_id');
    }

    public function test_el_codigo_no_se_repite_dentro_de_la_purificadora(): void
    {
        $this->cliente(['codigo' => 'C-001']);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), [
                'nombre' => 'Otro cliente',
                'tipo' => 'casa',
                'codigo' => 'C-001',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('codigo');
    }

    public function test_el_buscador_ignora_tildes_y_mayusculas(): void
    {
        $this->cliente(['nombre' => 'Abarrotería El Sol']);
        $this->cliente(['nombre' => 'Taller El Amigo']);

        // Nadie escribe la tilde al buscar en mostrador.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index', ['buscar' => 'abarroteria']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Abarrotería El Sol');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index', ['buscar' => 'ABARROTERÍA']))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_el_buscador_tambien_encuentra_por_telefono(): void
    {
        $this->cliente(['nombre' => 'Familia Morales', 'telefono' => '5555-1234']);
        $this->cliente(['nombre' => 'Otro', 'telefono' => '4444-9999']);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index', ['buscar' => '5555']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Familia Morales');
    }

    public function test_se_pueden_filtrar_los_clientes_con_garrafones_sin_devolver(): void
    {
        $this->cliente(['nombre' => 'Con garrafones', 'garrafones_prestados' => 8]);
        $this->cliente(['nombre' => 'Sin garrafones', 'garrafones_prestados' => 0]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index', ['con_garrafones' => true]))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.garrafones_prestados', 8);
    }

    public function test_los_inactivos_quedan_fuera_salvo_que_se_pidan(): void
    {
        $this->cliente(['nombre' => 'Activo']);
        $this->cliente(['nombre' => 'Dado de baja', 'activo' => false]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertJsonCount(1, 'data');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index', ['incluir_inactivos' => true]))
            ->assertJsonCount(2, 'data');
    }

    public function test_no_se_elimina_un_cliente_con_saldo_pendiente(): void
    {
        $cliente = $this->cliente(['saldo_credito' => 350]);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.clientes.destroy', $cliente))
            ->assertStatus(409);

        $this->assertNotSoftDeleted($cliente);
    }

    public function test_no_se_elimina_un_cliente_con_garrafones_prestados(): void
    {
        $cliente = $this->cliente(['garrafones_prestados' => 3]);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.clientes.destroy', $cliente))
            ->assertStatus(409);

        $this->assertNotSoftDeleted($cliente);
    }

    public function test_se_elimina_un_cliente_sin_cuentas_abiertas(): void
    {
        $cliente = $this->cliente();

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.clientes.destroy', $cliente))
            ->assertNoContent();

        $this->assertSoftDeleted($cliente);
    }

    public function test_se_guardan_los_precios_especiales_del_cliente(): void
    {
        $cliente = $this->cliente();
        $garrafon = Producto::factory()->garrafon()->create(['empresa_id' => $this->empresa->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.clientes.precios', $cliente), [
                'precios' => [
                    ['producto_id' => $garrafon->id, 'precio' => 13],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.precios_especiales.0.precio', '13.00');

        $this->assertDatabaseHas('precios_cliente', [
            'cliente_id' => $cliente->id,
            'producto_id' => $garrafon->id,
            'precio' => 13,
        ]);
    }

    public function test_enviar_una_lista_vacia_borra_los_precios_especiales(): void
    {
        $cliente = $this->cliente();
        $garrafon = Producto::factory()->garrafon()->create(['empresa_id' => $this->empresa->id]);
        $cliente->precios()->create([
            'empresa_id' => $this->empresa->id,
            'producto_id' => $garrafon->id,
            'precio' => 13,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.clientes.precios', $cliente), ['precios' => []])
            ->assertOk();

        $this->assertDatabaseCount('precios_cliente', 0);
    }

    public function test_el_repartidor_consulta_clientes_pero_no_los_crea(): void
    {
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();
        $this->cliente();

        $this->actingAs($repartidor, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($repartidor, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), ['nombre' => 'Nuevo', 'tipo' => 'casa'])
            ->assertForbidden();
    }
}
