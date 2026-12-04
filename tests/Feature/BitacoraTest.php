<?php

namespace Tests\Feature;

use App\Models\Bitacora;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Quién cambió qué.
 *
 * Con una sola persona de confianza no hace falta; con tres empleados,
 * es la única forma de saber quién le puso a un cliente un precio que
 * no era.
 */
class BitacoraTest extends TestCase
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

    public function test_queda_anotado_quien_le_cambio_el_precio_a_un_producto(): void
    {
        $garrafon = Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Garrafón 5 galones',
            'precio_base' => 15,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.productos.update', $garrafon), [
                'nombre' => 'Garrafón 5 galones',
                'tipo' => $garrafon->tipo,
                'precio_base' => 8,
            ])
            ->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.bitacora.index'))
            ->assertOk()
            ->assertJsonPath('data.0.sobre', 'producto')
            ->assertJsonPath('data.0.accion', Bitacora::ACCION_CAMBIO)
            ->assertJsonPath('data.0.titulo', 'Garrafón 5 galones')
            ->assertJsonPath('data.0.usuario.nombre', $this->admin->name)
            ->assertJsonPath('data.0.cambios.precio_base.antes', '15.00')
            ->assertJsonPath('data.0.cambios.precio_base.despues', 8);
    }

    public function test_lo_que_se_mueve_solo_con_cada_venta_no_llena_la_bitacora(): void
    {
        $garrafon = Producto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'existencia' => 100,
        ]);

        $this->actingAs($this->admin, 'sanctum');

        // La existencia baja con cada venta: anotarla escondería los
        // cambios que sí hizo alguien a propósito.
        $garrafon->update(['existencia' => 99]);

        $this->assertDatabaseCount('bitacora', 0);
    }

    public function test_la_contrasena_se_anota_pero_no_se_guarda(): void
    {
        $pedro = User::factory()->repartidor()->deEmpresa($this->empresa)->create();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.usuarios.contrasena', $pedro), [
                'password' => 'laNuevaDePedro',
                'password_confirmation' => 'laNuevaDePedro',
            ])
            ->assertOk();

        $linea = Bitacora::where('sobre', 'cuenta')->latest('id')->firstOrFail();

        $this->assertSame('cambiada', $linea->cambios['contraseña']['despues']);
        $this->assertStringNotContainsString('laNuevaDePedro', json_encode($linea->cambios));
    }

    public function test_no_se_ve_la_bitacora_de_otra_purificadora(): void
    {
        $otra = Empresa::factory()->create();

        Bitacora::create([
            'empresa_id' => $otra->id,
            'fecha_hora' => now(),
            'accion' => Bitacora::ACCION_CAMBIO,
            'sobre' => 'producto',
            'titulo' => 'Garrafón de la otra purificadora',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.bitacora.index'))
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_el_mostrador_no_entra_a_la_bitacora(): void
    {
        $mostrador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($mostrador, 'sanctum')
            ->getJson(route('api.v1.bitacora.index'))
            ->assertForbidden();
    }

    public function test_lo_que_pasa_sin_sesion_no_inventa_un_culpable(): void
    {
        // Una instalación desde la terminal no tiene a quién anotarle el
        // cambio; una fila sin nombre no responde la pregunta que la
        // bitácora existe para responder.
        Cliente::factory()->create(['empresa_id' => $this->empresa->id]);

        $this->assertDatabaseCount('bitacora', 0);
    }
}
