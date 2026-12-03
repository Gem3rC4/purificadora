<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Lo que hace falta para instalar el sistema en una purificadora
 * nueva: darle cuentas a su gente, poner sus datos y hacer que la
 * bodega pueda subir, no solo bajar.
 */
class ConfiguracionApiTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create(['nombre' => 'Purificadora Agua Viva']);
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
    }

    // ---------------------------------------------------------------
    // Cuentas
    // ---------------------------------------------------------------

    public function test_el_dueno_le_crea_cuenta_a_su_repartidor(): void
    {
        $pedro = Empleado::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Pedro Hernández',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.usuarios.store'), [
                'name' => 'Pedro Hernández',
                'email' => 'pedro@aguaviva.test',
                'password' => 'secreta123',
                'password_confirmation' => 'secreta123',
                'rol' => User::ROL_REPARTIDOR,
                'empleado_id' => $pedro->id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.rol', User::ROL_REPARTIDOR)
            ->assertJsonMissingPath('data.password');

        // Queda ligado a su empleado: es lo que hace que el sistema sepa
        // cuál es su ruta.
        $this->assertSame(
            User::where('email', 'pedro@aguaviva.test')->value('id'),
            $pedro->fresh()->user_id,
        );
    }

    public function test_la_cuenta_nueva_sirve_para_entrar(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.usuarios.store'), [
                'name' => 'Ana del mostrador',
                'email' => 'ana@aguaviva.test',
                'password' => 'secreta123',
                'password_confirmation' => 'secreta123',
                'rol' => User::ROL_OPERADOR,
            ])->assertCreated();

        $this->postJson(route('api.v1.login'), [
            'email' => 'ana@aguaviva.test',
            'password' => 'secreta123',
        ])
            ->assertOk()
            ->assertJsonPath('usuario.rol', User::ROL_OPERADOR);
    }

    public function test_las_dos_contrasenas_tienen_que_coincidir(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.usuarios.store'), [
                'name' => 'Ana',
                'email' => 'ana@aguaviva.test',
                'password' => 'secreta123',
                'password_confirmation' => 'otracosa456',
                'rol' => User::ROL_OPERADOR,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('errors.password.0', 'Las dos contraseñas no coinciden.');
    }

    public function test_editar_sin_tocar_la_contrasena_la_deja_igual(): void
    {
        $ana = User::factory()->operador()->deEmpresa($this->empresa)->create([
            'password' => Hash::make('laquesabe'),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.usuarios.update', $ana), [
                'name' => 'Ana María',
                'email' => $ana->email,
                'rol' => User::ROL_OPERADOR,
            ])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Ana María');

        $this->assertTrue(Hash::check('laquesabe', $ana->fresh()->password));
    }

    public function test_al_olvidar_la_contrasena_el_dueno_se_la_cambia(): void
    {
        $ana = User::factory()->operador()->deEmpresa($this->empresa)->create();
        $ana->createToken('su celular');

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.usuarios.contrasena', $ana), [
                'password' => 'nuevaclave9',
                'password_confirmation' => 'nuevaclave9',
            ])
            ->assertOk();

        $this->postJson(route('api.v1.login'), [
            'email' => $ana->email,
            'password' => 'nuevaclave9',
        ])->assertOk();

        // Sus sesiones anteriores se cierran.
        $this->assertDatabaseMissing('personal_access_tokens', ['name' => 'su celular']);
    }

    public function test_no_se_queda_la_purificadora_sin_administrador(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.usuarios.update', $this->admin), [
                'name' => $this->admin->name,
                'email' => $this->admin->email,
                'rol' => User::ROL_OPERADOR,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('rol');

        $this->assertSame(User::ROL_ADMIN, $this->admin->fresh()->rol);
    }

    public function test_nadie_se_desactiva_a_si_mismo(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.usuarios.destroy', $this->admin))
            ->assertUnprocessable();

        $this->assertTrue($this->admin->fresh()->activo);
    }

    public function test_desactivar_una_cuenta_le_cierra_las_sesiones(): void
    {
        $ana = User::factory()->operador()->deEmpresa($this->empresa)->create();
        $ana->createToken('su computadora');

        $this->actingAs($this->admin, 'sanctum')
            ->deleteJson(route('api.v1.usuarios.destroy', $ana))
            ->assertOk();

        $this->assertFalse($ana->fresh()->activo);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_el_mostrador_no_administra_cuentas(): void
    {
        $operador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($operador, 'sanctum')
            ->getJson(route('api.v1.usuarios.index'))
            ->assertForbidden();
    }

    public function test_no_se_ven_las_cuentas_de_otra_purificadora(): void
    {
        User::factory()->create();   // de otra empresa

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.usuarios.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_no_se_le_cambia_la_contrasena_a_gente_de_otra_purificadora(): void
    {
        $ajena = User::factory()->admin()->create();   // de otra empresa

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.usuarios.contrasena', $ajena), [
                'password' => 'meloapropio',
                'password_confirmation' => 'meloapropio',
            ])
            ->assertNotFound();

        $this->postJson(route('api.v1.login'), [
            'email' => $ajena->email,
            'password' => 'meloapropio',
        ])->assertUnprocessable();
    }

    public function test_no_se_edita_una_cuenta_de_otra_purificadora(): void
    {
        $ajena = User::factory()->admin()->create();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.usuarios.update', $ajena), [
                'name' => 'Secuestrada',
                'email' => $ajena->email,
                'rol' => User::ROL_ADMIN,
            ])
            ->assertNotFound();

        $this->assertNotSame('Secuestrada', $ajena->fresh()->name);
    }

    // ---------------------------------------------------------------
    // Datos de la purificadora
    // ---------------------------------------------------------------

    public function test_el_dueno_corrige_los_datos_de_su_purificadora(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.mi-empresa.update'), [
                'nombre' => 'Purificadora Agua Viva, S.A.',
                'nit' => '1234567-8',
                'telefono' => '7886-5544',
                'direccion' => '3a calle 5-20 zona 1',
                'municipio' => 'Cuilapa',
            ])
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Purificadora Agua Viva, S.A.')
            ->assertJsonPath('data.nit', '1234567-8');
    }

    public function test_el_mostrador_no_cambia_los_datos_de_la_purificadora(): void
    {
        $operador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($operador, 'sanctum')
            ->getJson(route('api.v1.mi-empresa.show'))
            ->assertForbidden();
    }

    // ---------------------------------------------------------------
    // La bodega ahora sube
    // ---------------------------------------------------------------

    public function test_registrar_la_produccion_del_dia_sube_la_existencia(): void
    {
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'existencia' => 120,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.inventario.movimientos.store'), [
                'producto_id' => $garrafon->id,
                'tipo' => MovimientoInventario::TIPO_PRODUCCION,
                'cantidad' => 500,
            ])
            ->assertCreated()
            ->assertJsonPath('data.existencia_anterior', '120.00')
            ->assertJsonPath('data.existencia_nueva', '620.00');

        $this->assertSame('620.00', $garrafon->fresh()->existencia);
    }

    public function test_la_merma_baja_la_existencia(): void
    {
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'existencia' => 100,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.inventario.movimientos.store'), [
                'producto_id' => $garrafon->id,
                'tipo' => MovimientoInventario::TIPO_MERMA,
                'cantidad' => 3,
                'concepto' => 'Se quebraron al cargar',
            ])->assertCreated();

        $this->assertSame('97.00', $garrafon->fresh()->existencia);
    }

    public function test_no_se_descuenta_mas_de_lo_que_hay(): void
    {
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Garrafón 5 galones',
            'existencia' => 10,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.inventario.movimientos.store'), [
                'producto_id' => $garrafon->id,
                'tipo' => MovimientoInventario::TIPO_MERMA,
                'cantidad' => 50,
                'concepto' => 'Prueba',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cantidad');

        $this->assertSame('10.00', $garrafon->fresh()->existencia);
    }

    public function test_un_ajuste_necesita_explicacion(): void
    {
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'existencia' => 100,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.inventario.movimientos.store'), [
                'producto_id' => $garrafon->id,
                'tipo' => MovimientoInventario::TIPO_AJUSTE,
                'cantidad' => -8,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('concepto');
    }

    public function test_el_kardex_junta_la_produccion_con_las_ventas(): void
    {
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 0,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.inventario.movimientos.store'), [
                'producto_id' => $garrafon->id,
                'tipo' => MovimientoInventario::TIPO_PRODUCCION,
                'cantidad' => 200,
            ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => 'planta',
                'forma_pago' => 'contado',
                'items' => [['producto_id' => $garrafon->id, 'cantidad' => 30]],
            ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.inventario.movimientos', ['producto_id' => $garrafon->id]))
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.tipo', MovimientoInventario::TIPO_VENTA_PLANTA)
            ->assertJsonPath('data.1.tipo', MovimientoInventario::TIPO_PRODUCCION);

        $this->assertSame('170.00', $garrafon->fresh()->existencia);
    }

    public function test_el_resumen_avisa_de_lo_que_quedo_en_negativo(): void
    {
        Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'existencia' => -24,
        ]);
        Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'existencia' => 5,
            'existencia_minima' => 80,
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.inventario.resumen'))
            ->assertOk()
            ->assertJsonPath('data.productos_en_negativo', 1)
            ->assertJsonPath('data.productos_bajo_minimo', 1);
    }

    public function test_lo_que_no_se_vendio_en_la_ruta_vuelve_a_la_bodega(): void
    {
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);

        $jornada = JornadaRuta::findOrFail(
            $this->actingAs($this->admin, 'sanctum')
                ->postJson(route('api.v1.jornadas.store'), [
                    'ruta_id' => Ruta::factory()->create(['empresa_id' => $this->empresa->id])->id,
                    'repartidor_id' => Empleado::factory()->create(['empresa_id' => $this->empresa->id])->id,
                    'carga' => [['producto_id' => $garrafon->id, 'cantidad' => 500]],
                ])->assertCreated()->json('data.id'),
        );

        // Salieron los 500: la bodega queda en cero.
        $this->assertSame('0.00', $garrafon->fresh()->existencia);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => 'ruta',
                'jornada_ruta_id' => $jornada->id,
                'forma_pago' => 'contado',
                'items' => [['producto_id' => $garrafon->id, 'cantidad' => 120]],
            ])->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $jornada), [
                'regreso' => [['producto_id' => $garrafon->id, 'cantidad' => 380]],
                'conteo' => [['denominacion' => 100, 'cantidad' => 18]],
            ])->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $jornada), [])
            ->assertOk();

        // Los 380 que no se vendieron están de vuelta.
        $this->assertSame('380.00', $garrafon->fresh()->existencia);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.inventario.movimientos', [
                'producto_id' => $garrafon->id,
                'tipo' => MovimientoInventario::TIPO_RETORNO_RUTA,
            ]))
            ->assertOk()
            ->assertJsonPath('data.0.cantidad', '380.00');
    }
}
