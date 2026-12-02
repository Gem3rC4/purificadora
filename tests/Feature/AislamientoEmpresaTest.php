<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El sistema es multiempresa: una purificadora nunca debe ver los datos de
 * otra. Estas pruebas son la red de seguridad de esa promesa.
 */
class AislamientoEmpresaTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_listado_solo_muestra_clientes_de_la_propia_purificadora(): void
    {
        $miEmpresa = Empresa::factory()->create();
        $otraEmpresa = Empresa::factory()->create();

        Cliente::factory()->create(['empresa_id' => $miEmpresa->id, 'nombre' => 'Tienda Doña Rosa']);
        Cliente::factory()->create(['empresa_id' => $otraEmpresa->id, 'nombre' => 'Cliente ajeno']);

        $usuario = User::factory()->deEmpresa($miEmpresa)->create();

        $this->actingAs($usuario, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Tienda Doña Rosa');
    }

    public function test_no_se_puede_abrir_un_cliente_de_otra_purificadora(): void
    {
        $ajeno = Cliente::factory()->create();
        $usuario = User::factory()->create();

        $this->actingAs($usuario, 'sanctum')
            ->getJson(route('api.v1.clientes.show', $ajeno))
            ->assertNotFound();
    }

    public function test_no_se_puede_modificar_un_producto_de_otra_purificadora(): void
    {
        $ajeno = Producto::factory()->create(['nombre' => 'Garrafón ajeno']);
        $usuario = User::factory()->admin()->create();

        $this->actingAs($usuario, 'sanctum')
            ->putJson(route('api.v1.productos.update', $ajeno), [
                'nombre' => 'Secuestrado',
                'tipo' => Producto::TIPO_GARRAFON,
                'precio_base' => 1,
            ])
            ->assertNotFound();

        $this->assertSame('Garrafón ajeno', $ajeno->fresh()->nombre);
    }

    public function test_un_cliente_nuevo_toma_la_empresa_del_usuario(): void
    {
        $usuario = User::factory()->admin()->create();

        $this->actingAs($usuario, 'sanctum')
            ->postJson(route('api.v1.clientes.store'), [
                'nombre' => 'Familia Morales',
                'tipo' => 'casa',
            ])
            ->assertCreated();

        $this->assertDatabaseHas('clientes', [
            'nombre' => 'Familia Morales',
            'empresa_id' => $usuario->empresa_id,
        ]);
    }

    public function test_un_usuario_de_una_purificadora_desactivada_queda_bloqueado(): void
    {
        $empresa = Empresa::factory()->inactiva()->create();
        $usuario = User::factory()->deEmpresa($empresa)->create();

        $this->actingAs($usuario, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertForbidden();
    }

    public function test_sin_autenticar_no_se_listan_clientes(): void
    {
        Cliente::factory()->create();

        $this->getJson(route('api.v1.clientes.index'))->assertUnauthorized();
    }
}
