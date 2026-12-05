<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutenticacionTest extends TestCase
{
    use RefreshDatabase;

    public function test_el_usuario_recibe_un_token_con_credenciales_validas(): void
    {
        $empresa = Empresa::factory()->create(['nombre' => 'Purificadora Agua Viva']);
        $usuario = User::factory()->admin()->deEmpresa($empresa)->create([
            'email' => 'carlos@aguaviva.test',
        ]);

        $respuesta = $this->postJson(route('api.v1.login'), [
            'email' => 'carlos@aguaviva.test',
            'password' => 'password',
            'dispositivo' => 'celular de Pedro',
        ]);

        $respuesta->assertOk()
            ->assertJsonPath('usuario.id', $usuario->id)
            ->assertJsonPath('usuario.rol', User::ROL_ADMIN)
            ->assertJsonPath('usuario.empresa.nombre', 'Purificadora Agua Viva')
            ->assertJsonStructure(['token', 'usuario' => ['id', 'nombre', 'email', 'rol']]);

        $this->assertNotNull($usuario->fresh()->ultimo_acceso_at);
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $usuario->id,
            'name' => 'celular de Pedro',
        ]);
    }

    /**
     * El repartidor entra y el sistema tiene que saber de inmediato qué
     * empleado es: de ahí sale cuál es su ruta. Antes venía en blanco,
     * porque al entrar todavía no había nadie autenticado y el filtro de
     * empresa cerraba la consulta.
     */
    public function test_al_entrar_el_sistema_ya_sabe_que_empleado_es(): void
    {
        $empresa = Empresa::factory()->create();
        $usuario = User::factory()->repartidor()->deEmpresa($empresa)->create([
            'email' => 'juan@aguaviva.test',
        ]);

        $empleado = Empleado::factory()->create([
            'empresa_id' => $empresa->id,
            'user_id' => $usuario->id,
        ]);

        $this->postJson(route('api.v1.login'), [
            'email' => 'juan@aguaviva.test',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('usuario.empleado_id', $empleado->id);
    }

    public function test_quien_no_es_empleado_entra_igual(): void
    {
        User::factory()->admin()->create(['email' => 'carlos@aguaviva.test']);

        $this->postJson(route('api.v1.login'), [
            'email' => 'carlos@aguaviva.test',
            'password' => 'password',
        ])
            ->assertOk()
            ->assertJsonPath('usuario.empleado_id', null);
    }

    public function test_la_contrasena_incorrecta_no_entrega_token(): void
    {
        User::factory()->create(['email' => 'carlos@aguaviva.test']);

        $this->postJson(route('api.v1.login'), [
            'email' => 'carlos@aguaviva.test',
            'password' => 'equivocada',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_un_usuario_desactivado_no_puede_entrar(): void
    {
        User::factory()->inactivo()->create(['email' => 'exrepartidor@aguaviva.test']);

        $this->postJson(route('api.v1.login'), [
            'email' => 'exrepartidor@aguaviva.test',
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_un_usuario_de_una_purificadora_desactivada_no_puede_entrar(): void
    {
        $empresa = Empresa::factory()->inactiva()->create();
        User::factory()->deEmpresa($empresa)->create(['email' => 'dueno@morosa.test']);

        $this->postJson(route('api.v1.login'), [
            'email' => 'dueno@morosa.test',
            'password' => 'password',
        ])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_el_perfil_requiere_token(): void
    {
        $this->getJson(route('api.v1.perfil'))->assertUnauthorized();
    }

    public function test_el_perfil_devuelve_al_usuario_autenticado(): void
    {
        $usuario = User::factory()->repartidor()->create();

        $this->actingAs($usuario, 'sanctum')
            ->getJson(route('api.v1.perfil'))
            ->assertOk()
            ->assertJsonPath('data.id', $usuario->id)
            ->assertJsonPath('data.rol', User::ROL_REPARTIDOR)
            ->assertJsonMissingPath('data.password');
    }

    public function test_el_logout_borra_solo_el_token_en_uso(): void
    {
        $usuario = User::factory()->create();
        $usuario->createToken('otro celular');
        $token = $usuario->createToken('celular actual')->plainTextToken;

        $this->withHeader('Authorization', "Bearer {$token}")
            ->postJson(route('api.v1.logout'))
            ->assertOk();

        $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'celular actual']);
        $this->assertDatabaseHas('personal_access_tokens', ['name' => 'otro celular']);
    }
}
