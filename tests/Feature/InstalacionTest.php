<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Scopes\EmpresaScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * Dar de alta una purificadora nueva: el primer paso al llegar a un
 * cliente, y lo único que no se puede hacer desde el sistema mismo.
 */
class InstalacionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array<string, string>  $extra
     */
    private function instalar(array $extra = [], string $clave = 'clavedeprueba'): PendingCommand
    {
        putenv("PURIFICADORA_CLAVE={$clave}");
        $_SERVER['PURIFICADORA_CLAVE'] = $clave;

        return $this->artisan('purificadora:instalar', array_merge([
            '--nombre' => 'Purificadora Cristal Azul',
            '--comercial' => 'Cristal Azul',
            '--nit' => '7654321-0',
            '--municipio' => 'Barberena',
            '--departamento' => 'Santa Rosa',
            '--admin' => 'Lucía Morales',
            '--email' => 'dueno@cristalazul.test',
            '--no-interaction' => true,
        ], $extra));
    }

    protected function tearDown(): void
    {
        putenv('PURIFICADORA_CLAVE');
        unset($_SERVER['PURIFICADORA_CLAVE']);

        parent::tearDown();
    }

    public function test_queda_la_purificadora_con_su_administrador_y_su_catalogo(): void
    {
        $this->instalar()->assertSuccessful()->run();

        $empresa = Empresa::withoutGlobalScopes()->where('nombre', 'Purificadora Cristal Azul')->first();

        $this->assertNotNull($empresa);
        $this->assertSame('Cristal Azul', $empresa->nombre_comercial);
        $this->assertSame('Barberena', $empresa->municipio);

        $admin = User::withoutGlobalScopes()->where('email', 'dueno@cristalazul.test')->first();

        $this->assertNotNull($admin);
        $this->assertSame(User::ROL_ADMIN, $admin->rol);
        $this->assertSame($empresa->id, $admin->empresa_id);
        $this->assertTrue(Hash::check('clavedeprueba', $admin->password));

        // Con qué arranca el primer día: sin productos no se puede vender.
        EmpresaScope::paraEmpresa($empresa->id, function () {
            $this->assertSame(3, Producto::count());
            $this->assertSame(7, CategoriaGasto::count());
            $this->assertNotNull(Producto::where('codigo', 'GAR-5G')->first());
        });
    }

    public function test_el_administrador_nuevo_puede_entrar_y_configurar_lo_suyo(): void
    {
        $this->instalar()->assertSuccessful()->run();

        $respuesta = $this->postJson(route('api.v1.login'), [
            'email' => 'dueno@cristalazul.test',
            'password' => 'clavedeprueba',
        ])->assertOk();

        $token = $respuesta->json('token');

        $this->withToken($token)
            ->getJson(route('api.v1.mi-empresa.show'))
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Purificadora Cristal Azul');

        $this->withToken($token)
            ->getJson(route('api.v1.usuarios.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_la_purificadora_nueva_no_ve_nada_de_la_vecina(): void
    {
        // Una purificadora que ya estaba trabajando.
        $vecina = Empresa::factory()->create(['nombre' => 'Purificadora Agua Viva']);
        $suDueno = User::factory()->admin()->deEmpresa($vecina)->create();
        Cliente::factory()->count(4)->create(['empresa_id' => $vecina->id]);
        Producto::factory()->garrafon()->create(['empresa_id' => $vecina->id]);

        $this->instalar()->assertSuccessful()->run();

        $nuevo = User::withoutGlobalScopes()->where('email', 'dueno@cristalazul.test')->first();

        $this->actingAs($nuevo, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Solo los tres de su propio catálogo, no el de la vecina.
        $this->actingAs($nuevo, 'sanctum')
            ->getJson(route('api.v1.productos.index'))
            ->assertOk()
            ->assertJsonCount(3, 'data');

        // Y la vecina sigue viendo lo suyo, intacto.
        $this->actingAs($suDueno, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonCount(4, 'data');
    }

    public function test_el_inicio_no_se_rompe_con_una_purificadora_recien_instalada(): void
    {
        $this->instalar()->assertSuccessful()->run();

        $nuevo = User::withoutGlobalScopes()->where('email', 'dueno@cristalazul.test')->first();

        // Es la primera pantalla que ve el cliente, y no hay ni una venta.
        foreach ([
            'api.v1.inicio',
            'api.v1.reportes.resultado',
            'api.v1.reportes.corte',
            'api.v1.creditos.resumen',
            'api.v1.garrafones.resumen',
            'api.v1.inventario.resumen',
        ] as $pantalla) {
            $this->actingAs($nuevo, 'sanctum')
                ->getJson(route($pantalla))
                ->assertOk();
        }
    }

    public function test_no_se_instala_dos_veces_la_misma_purificadora(): void
    {
        $this->instalar()->assertSuccessful()->run();
        $this->instalar()->assertFailed()->run();

        $this->assertSame(
            1,
            Empresa::withoutGlobalScopes()->where('nombre', 'Purificadora Cristal Azul')->count(),
        );
    }

    public function test_no_se_repite_un_correo_que_ya_tiene_cuenta(): void
    {
        $otra = Empresa::factory()->create();
        User::factory()->deEmpresa($otra)->create(['email' => 'dueno@cristalazul.test']);

        $this->instalar(['--nombre' => 'Purificadora Otra'])->assertFailed()->run();

        $this->assertDatabaseMissing('empresas', ['nombre' => 'Purificadora Otra']);
    }

    public function test_una_contrasena_corta_no_pasa(): void
    {
        $this->instalar(clave: 'corta')->assertFailed()->run();

        $this->assertDatabaseMissing('empresas', ['nombre' => 'Purificadora Cristal Azul']);
    }

    public function test_sin_terminal_y_sin_la_clave_en_el_entorno_no_instala_nada(): void
    {
        putenv('PURIFICADORA_CLAVE');
        unset($_SERVER['PURIFICADORA_CLAVE']);

        $this->artisan('purificadora:instalar', [
            '--nombre' => 'Purificadora Sin Clave',
            '--email' => 'x@y.test',
            '--no-interaction' => true,
        ])->assertFailed()->run();

        $this->assertDatabaseMissing('empresas', ['nombre' => 'Purificadora Sin Clave']);
    }

    public function test_se_puede_instalar_sin_el_catalogo_de_arranque(): void
    {
        $this->instalar(['--sin-catalogo' => true])->assertSuccessful()->run();

        $empresa = Empresa::withoutGlobalScopes()->where('nombre', 'Purificadora Cristal Azul')->first();

        EmpresaScope::paraEmpresa($empresa->id, function () {
            $this->assertSame(0, Producto::count());
            $this->assertSame(0, CategoriaGasto::count());
        });
    }
}
