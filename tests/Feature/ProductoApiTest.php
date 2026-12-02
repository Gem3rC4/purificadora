<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductoApiTest extends TestCase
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

    private function garrafon(array $atributos = []): Producto
    {
        return Producto::factory()->garrafon()->create([
            ...$atributos,
            'empresa_id' => $this->empresa->id,
        ]);
    }

    public function test_se_puede_crear_un_producto(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.productos.store'), [
                'codigo' => 'GAR-5G',
                'nombre' => 'Garrafón 5 galones',
                'tipo' => Producto::TIPO_GARRAFON,
                'precio_base' => 15,
                'costo' => 4.5,
                'retornable' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'Garrafón 5 galones')
            ->assertJsonPath('data.precio_base', '15.00')
            ->assertJsonPath('data.retornable', true);
    }

    public function test_el_precio_es_obligatorio_y_no_puede_ser_negativo(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.productos.store'), [
                'nombre' => 'Garrafón',
                'tipo' => Producto::TIPO_GARRAFON,
                'precio_base' => -5,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('precio_base');
    }

    public function test_devuelve_el_precio_especial_cuando_se_pide_para_un_cliente(): void
    {
        $garrafon = $this->garrafon(['precio_base' => 15]);

        $tienda = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tienda Doña Rosa',
        ]);
        $tienda->precios()->create([
            'empresa_id' => $this->empresa->id,
            'producto_id' => $garrafon->id,
            'precio' => 13,
        ]);

        $casa = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.productos.index', ['cliente_id' => $tienda->id]))
            ->assertOk()
            ->assertJsonPath('data.0.precio_para_cliente', '13.00');

        // Sin precio pactado, le toca el precio de lista.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.productos.index', ['cliente_id' => $casa->id]))
            ->assertOk()
            ->assertJsonPath('data.0.precio_para_cliente', '15.00');
    }

    public function test_el_precio_de_un_cliente_ajeno_no_se_aplica(): void
    {
        $this->garrafon(['precio_base' => 15]);
        $clienteAjeno = Cliente::factory()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.productos.index', ['cliente_id' => $clienteAjeno->id]))
            ->assertOk()
            ->assertJsonMissingPath('data.0.precio_para_cliente');
    }

    public function test_el_repartidor_no_ve_el_costo(): void
    {
        $this->garrafon(['costo' => 4.5]);
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.productos.index'))
            ->assertJsonPath('data.0.costo', '4.50');

        $this->actingAs($repartidor, 'sanctum')
            ->getJson(route('api.v1.productos.index'))
            ->assertOk()
            ->assertJsonMissingPath('data.0.costo');
    }

    public function test_se_pueden_pedir_solo_los_productos_vendibles(): void
    {
        $this->garrafon(['nombre' => 'Garrafón 5 galones']);
        Producto::factory()->insumo()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tapones',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.productos.index'))
            ->assertJsonCount(2, 'data');

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.productos.index', ['solo_vendibles' => true]))
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Garrafón 5 galones');
    }

    public function test_marca_los_productos_bajo_el_minimo(): void
    {
        $this->garrafon([
            'nombre' => 'Escaso',
            'existencia' => 5,
            'existencia_minima' => 20,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.productos.index'))
            ->assertOk()
            ->assertJsonPath('data.0.bajo_minimo', true);
    }

    public function test_no_se_elimina_un_producto_con_movimientos(): void
    {
        $producto = $this->garrafon();
        MovimientoInventario::create([
            'empresa_id' => $this->empresa->id,
            'producto_id' => $producto->id,
            'fecha_hora' => now(),
            'tipo' => MovimientoInventario::TIPO_PRODUCCION,
            'cantidad' => 100,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.productos.destroy', $producto))
            ->assertStatus(409);

        $this->assertNotSoftDeleted($producto);
    }

    public function test_se_elimina_un_producto_sin_movimientos(): void
    {
        $producto = $this->garrafon();

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.productos.destroy', $producto))
            ->assertNoContent();

        $this->assertSoftDeleted($producto);
    }

    public function test_el_repartidor_no_puede_cambiar_precios(): void
    {
        $producto = $this->garrafon();
        $repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($repartidor, 'sanctum')
            ->putJson(route('api.v1.productos.update', $producto), [
                'nombre' => $producto->nombre,
                'tipo' => Producto::TIPO_GARRAFON,
                'precio_base' => 1,
            ])
            ->assertForbidden();

        $this->assertSame('15.00', $producto->fresh()->precio_base);
    }
}
