<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\MovimientoGarrafon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Dos cosas que pasan en la calle y no tenían dónde anotarse.
 *
 * El cliente que no compra hoy pero entrega cinco vacíos, y la casa
 * nueva que para el camión. Las dos se resolvían llamando a la planta o
 * en un papel que se perdía.
 */
class LoQueElRepartidorAnotaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $repartidor;

    private JornadaRuta $jornada;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();
        $this->jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        Empleado::withoutGlobalScopes()->whereKey($this->jornada->repartidor_id)
            ->update(['user_id' => $this->repartidor->id]);
    }

    private function cliente(int $prestados = 6): Cliente
    {
        return Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'ruta_id' => $this->jornada->ruta_id,
            'nombre' => 'Doña Marta',
            'garrafones_prestados' => $prestados,
        ]);
    }

    public function test_el_cliente_devuelve_vacios_sin_comprar_nada(): void
    {
        $marta = $this->cliente();

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'uuid' => (string) Str::uuid(),
                'cliente_id' => $marta->id,
                'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
                'cantidad' => 5,
                'jornada_ruta_id' => $this->jornada->id,
            ])
            ->assertCreated();

        $this->assertSame(1, $marta->fresh()->garrafones_prestados);
    }

    public function test_la_misma_devolucion_mandada_dos_veces_se_anota_una_sola(): void
    {
        $marta = $this->cliente();
        $uuid = (string) Str::uuid();

        $devolver = fn () => $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'uuid' => $uuid,
                'cliente_id' => $marta->id,
                'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
                'cantidad' => 5,
                'jornada_ruta_id' => $this->jornada->id,
            ]);

        $devolver()->assertCreated();
        $devolver()->assertCreated();

        $this->assertSame(1, MovimientoGarrafon::count());
        $this->assertSame(1, $marta->fresh()->garrafones_prestados);
    }

    public function test_el_repartidor_no_puede_dar_por_perdido_un_garrafon(): void
    {
        $marta = $this->cliente();

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $marta->id,
                'tipo' => MovimientoGarrafon::TIPO_PERDIDA,
                'cantidad' => 2,
                'cobrar_al_cliente' => true,
                'precio_envase' => 60,
            ])
            ->assertStatus(422)
            ->assertJsonPath('errors.tipo.0', 'Desde la ruta solo se pueden anotar envases devueltos.');

        $this->assertSame(6, $marta->fresh()->garrafones_prestados);
    }

    public function test_la_oficina_si_puede_dar_por_perdido_un_garrafon(): void
    {
        $admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $marta = $this->cliente();

        $this->actingAs($admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $marta->id,
                'tipo' => MovimientoGarrafon::TIPO_PERDIDA,
                'cantidad' => 2,
                'cobrar_al_cliente' => true,
                'precio_envase' => 60,
            ])
            ->assertCreated();

        $this->assertSame(4, $marta->fresh()->garrafones_prestados);
    }

    public function test_nadie_devuelve_mas_vacios_de_los_que_tiene(): void
    {
        $marta = $this->cliente(2);

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $marta->id,
                'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
                'cantidad' => 5,
            ])
            ->assertStatus(422);
    }

    public function test_la_casa_nueva_se_da_de_alta_desde_el_celular(): void
    {
        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.clientes.de-la-ruta'), [
                'uuid' => (string) Str::uuid(),
                'nombre' => 'Casa de la esquina',
                'telefono' => '5555-1234',
                'direccion' => 'Frente a la tienda',
                'ruta_id' => $this->jornada->ruta_id,
            ])
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'Casa de la esquina')
            ->assertJsonPath('data.activo', true)
            // Al que acaba de aparecer no se le fía hasta que la oficina
            // lo autorice.
            ->assertJsonPath('data.credito.permite', false);
    }

    public function test_el_alta_mandada_dos_veces_no_duplica_la_casa(): void
    {
        $uuid = (string) Str::uuid();

        $dar = fn () => $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.clientes.de-la-ruta'), [
                'uuid' => $uuid,
                'nombre' => 'Casa de la esquina',
                'ruta_id' => $this->jornada->ruta_id,
            ]);

        $primera = $dar()->assertCreated();
        $segunda = $dar()->assertCreated();

        $this->assertSame(1, Cliente::count());
        $this->assertSame($primera->json('data.id'), $segunda->json('data.id'));
    }

    public function test_la_casa_nueva_sin_nombre_no_se_guarda(): void
    {
        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.clientes.de-la-ruta'), ['nombre' => ''])
            ->assertStatus(422)
            ->assertJsonPath('errors.nombre.0', 'Escriba al menos el nombre de la casa.');
    }

    public function test_la_casa_nueva_no_se_cuela_a_otra_purificadora(): void
    {
        $ajena = JornadaRuta::factory()->paraEmpresa(Empresa::factory()->create())->create();

        $this->actingAs($this->repartidor, 'sanctum')
            ->postJson(route('api.v1.clientes.de-la-ruta'), [
                'nombre' => 'Casa de la esquina',
                'ruta_id' => $ajena->ruta_id,
            ])
            ->assertStatus(422);
    }
}
