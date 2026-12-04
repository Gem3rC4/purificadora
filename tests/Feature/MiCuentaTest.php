<?php

namespace Tests\Feature;

use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Cada quien cambia su propia contraseña.
 *
 * Antes solo el dueño podía, y solo las de otros: un repartidor que
 * sospechara que alguien le vio la suya tenía que ir a pedírselo.
 */
class MiCuentaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
    }

    public function test_el_repartidor_cambia_su_contrasena(): void
    {
        $juan = User::factory()->repartidor()->deEmpresa($this->empresa)->create([
            'password' => Hash::make('laDeAntes1'),
        ]);

        $this->actingAs($juan, 'sanctum')
            ->putJson(route('api.v1.perfil.contrasena'), [
                'actual' => 'laDeAntes1',
                'password' => 'laNueva2026',
                'password_confirmation' => 'laNueva2026',
            ])
            ->assertOk();

        $this->assertTrue(Hash::check('laNueva2026', $juan->fresh()->password));
    }

    public function test_sin_la_contrasena_de_ahora_no_se_cambia(): void
    {
        $juan = User::factory()->repartidor()->deEmpresa($this->empresa)->create([
            'password' => Hash::make('laDeAntes1'),
        ]);

        $this->actingAs($juan, 'sanctum')
            ->putJson(route('api.v1.perfil.contrasena'), [
                'actual' => 'meLaInvente',
                'password' => 'laNueva2026',
                'password_confirmation' => 'laNueva2026',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('actual');

        $this->assertTrue(Hash::check('laDeAntes1', $juan->fresh()->password));
    }

    public function test_al_cambiarla_se_cierran_las_sesiones_de_los_otros_aparatos(): void
    {
        $juan = User::factory()->repartidor()->deEmpresa($this->empresa)->create([
            'password' => Hash::make('laDeAntes1'),
        ]);

        // La del celular que se le quedó en la tienda.
        $juan->createToken('celular viejo');

        $token = $juan->createToken('el de ahora')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->putJson(route('api.v1.perfil.contrasena'), [
                'actual' => 'laDeAntes1',
                'password' => 'laNueva2026',
                'password_confirmation' => 'laNueva2026',
            ])
            ->assertOk();

        // Queda vivo solo el de aquí: si la cambió porque alguien se la
        // vio, de nada serviría dejarle el otro abierto.
        $this->assertSame(1, $juan->tokens()->count());
        $this->assertSame('el de ahora', $juan->tokens()->first()->name);
    }

    public function test_la_nueva_no_puede_ser_la_misma(): void
    {
        $juan = User::factory()->repartidor()->deEmpresa($this->empresa)->create([
            'password' => Hash::make('laDeAntes1'),
        ]);

        $this->actingAs($juan, 'sanctum')
            ->putJson(route('api.v1.perfil.contrasena'), [
                'actual' => 'laDeAntes1',
                'password' => 'laDeAntes1',
                'password_confirmation' => 'laDeAntes1',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('password');
    }

    public function test_el_comando_le_devuelve_la_entrada_al_dueno_que_la_olvido(): void
    {
        $dueno = User::factory()->admin()->deEmpresa($this->empresa)->create([
            'email' => 'dueno@aguaviva.test',
            'password' => Hash::make('laQueOlvido'),
        ]);

        $dueno->createToken('su celular');

        $this->artisan('usuario:clave', [
            'email' => 'dueno@aguaviva.test',
            '--cerrar-sesiones' => true,
        ])
            ->expectsQuestion('Contraseña nueva', 'otraVezAdentro1')
            ->expectsQuestion('Repítala', 'otraVezAdentro1')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('otraVezAdentro1', $dueno->fresh()->password));
        $this->assertSame(0, $dueno->tokens()->count());
    }

    public function test_el_comando_avisa_si_no_hay_tal_cuenta(): void
    {
        $this->artisan('usuario:clave', ['email' => 'nadie@aguaviva.test'])
            ->assertFailed();
    }
}
