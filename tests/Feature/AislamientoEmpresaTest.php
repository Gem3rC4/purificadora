<?php

namespace Tests\Feature;

use App\Http\Middleware\AsegurarEmpresaActiva;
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

    /**
     * La cabecera con la que el superadministrador elige purificadora no
     * puede ser una puerta: si un administrador cualquiera la manda, se
     * ignora y sigue viendo lo suyo.
     */
    public function test_la_cabecera_de_empresa_no_le_sirve_a_un_administrador(): void
    {
        $miEmpresa = Empresa::factory()->create();
        $otraEmpresa = Empresa::factory()->create();

        Cliente::factory()->create(['empresa_id' => $miEmpresa->id, 'nombre' => 'Tienda Doña Rosa']);
        Cliente::factory()->create(['empresa_id' => $otraEmpresa->id, 'nombre' => 'Cliente ajeno']);

        $admin = User::factory()->admin()->deEmpresa($miEmpresa)->create();

        $this->actingAs($admin, 'sanctum')
            ->withHeader(AsegurarEmpresaActiva::CABECERA_EMPRESA, (string) $otraEmpresa->id)
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Tienda Doña Rosa');
    }

    /** El superadministrador sin elegir purificadora no ve datos de nadie. */
    public function test_el_superadministrador_sin_elegir_purificadora_no_ve_nada(): void
    {
        Cliente::factory()->create();

        $this->actingAs(User::factory()->superadmin()->create(), 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_el_superadministrador_trabaja_en_la_purificadora_que_elige(): void
    {
        $empresa = Empresa::factory()->create();
        Cliente::factory()->create(['empresa_id' => $empresa->id, 'nombre' => 'Tienda Doña Rosa']);
        Cliente::factory()->create(['nombre' => 'De la otra purificadora']);

        $this->actingAs(User::factory()->superadmin()->create(), 'sanctum')
            ->withHeader(AsegurarEmpresaActiva::CABECERA_EMPRESA, (string) $empresa->id)
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Tienda Doña Rosa');
    }

    public function test_no_se_puede_entrar_a_una_purificadora_que_no_existe(): void
    {
        $this->actingAs(User::factory()->superadmin()->create(), 'sanctum')
            ->withHeader(AsegurarEmpresaActiva::CABECERA_EMPRESA, '99999')
            ->getJson(route('api.v1.clientes.index'))
            ->assertNotFound();
    }
}
