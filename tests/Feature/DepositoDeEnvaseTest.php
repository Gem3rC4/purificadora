<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Configuracion;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\MovimientoGarrafon;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * El dinero del envase.
 *
 * El sistema llevaba la cuenta de cuántos garrafones tenía cada cliente,
 * pero no de cuánto dejó en garantía por ellos: plata del cliente que
 * está en la caja de uno y que no aparecía en ningún lado.
 */
class DepositoDeEnvaseTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Cliente $cliente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $this->cliente = Cliente::factory()->create(['empresa_id' => $this->empresa->id]);

        Configuracion::create([
            'empresa_id' => $this->empresa->id,
            'clave' => 'deposito_por_garrafon',
            'valor' => '25.00',
        ]);
    }

    public function test_el_cliente_deja_deposito_por_los_garrafones_que_se_lleva(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $this->cliente->id,
                'tipo' => MovimientoGarrafon::TIPO_PRESTAMO,
                'cantidad' => 2,
                'cobrar_deposito' => true,
            ])
            ->assertCreated();

        // Dos garrafones a Q 25 de garantía cada uno.
        $this->assertSame('50.00', $this->cliente->fresh()->deposito_en_garantia);
    }

    public function test_al_devolver_los_envases_se_le_devuelve_su_dinero(): void
    {
        $this->cliente->update(['garrafones_prestados' => 2, 'deposito_en_garantia' => 50]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $this->cliente->id,
                'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
                'cantidad' => 2,
                'devolver_deposito' => true,
            ])
            ->assertCreated();

        $this->assertSame('0.00', $this->cliente->fresh()->deposito_en_garantia);
    }

    public function test_no_se_le_devuelve_mas_de_lo_que_dejo(): void
    {
        $this->cliente->update(['garrafones_prestados' => 3, 'deposito_en_garantia' => 25]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $this->cliente->id,
                'tipo' => MovimientoGarrafon::TIPO_DEVOLUCION,
                'cantidad' => 3,
                'devolver_deposito' => true,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('monto_deposito');

        $this->assertSame('25.00', $this->cliente->fresh()->deposito_en_garantia);
        $this->assertSame(3, $this->cliente->fresh()->garrafones_prestados);
    }

    public function test_el_garrafon_perdido_se_cubre_con_lo_que_dejo_en_garantia(): void
    {
        $this->cliente->update(['garrafones_prestados' => 1, 'deposito_en_garantia' => 25]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $this->cliente->id,
                'tipo' => MovimientoGarrafon::TIPO_PERDIDA,
                'cantidad' => 1,
                'usar_deposito' => true,
                'cobrar_al_cliente' => true,
                'precio_envase' => 40,
            ])
            ->assertCreated();

        $cliente = $this->cliente->fresh();

        // Se le queda el depósito y solo se le cobra la diferencia.
        $this->assertSame('0.00', $cliente->deposito_en_garantia);
        $this->assertSame('15.00', $cliente->saldo_credito);
    }

    public function test_si_el_deposito_cubre_el_envase_no_se_le_cobra_nada(): void
    {
        $this->cliente->update(['garrafones_prestados' => 1, 'deposito_en_garantia' => 50]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $this->cliente->id,
                'tipo' => MovimientoGarrafon::TIPO_PERDIDA,
                'cantidad' => 1,
                'usar_deposito' => true,
                'cobrar_al_cliente' => true,
                'precio_envase' => 25,
            ])
            ->assertCreated();

        $this->assertSame('0.00', $this->cliente->fresh()->saldo_credito);
    }

    public function test_el_corte_separa_el_deposito_de_la_ganancia(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $this->cliente->id,
                'tipo' => MovimientoGarrafon::TIPO_PRESTAMO,
                'cantidad' => 2,
                'cobrar_deposito' => true,
            ])
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.reportes.corte', [
                'desde' => today()->toDateString(),
                'hasta' => today()->toDateString(),
            ]))
            ->assertOk()
            // Entró a la caja...
            ->assertJsonPath('dinero.entro_de_depositos', fn ($m) => (float) $m === 50.0)
            ->assertJsonPath('dinero.quedo_en_caja', fn ($m) => (float) $m === 50.0)
            // ...pero no es ganancia: es deuda con el cliente.
            ->assertJsonPath('resultado.ganancia', fn ($m) => (float) $m === 0.0)
            ->assertJsonPath('depositos.en_garantia', fn ($m) => (float) $m === 50.0);
    }

    public function test_el_deposito_cobrado_en_la_ruta_entra_al_cuadre(): void
    {
        $jornada = JornadaRuta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'fecha' => today(),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.garrafones.movimientos'), [
                'cliente_id' => $this->cliente->id,
                'tipo' => MovimientoGarrafon::TIPO_PRESTAMO,
                'cantidad' => 1,
                'cobrar_deposito' => true,
                'jornada_ruta_id' => $jornada->id,
            ])
            ->assertCreated();

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.jornadas.show', $jornada))
            ->assertOk()
            // Es efectivo que el repartidor trae en la bolsa.
            ->assertJsonPath('data.dinero.depositos', fn ($m) => (float) $m === 25.0)
            ->assertJsonPath('data.dinero.debe_entregar', fn ($m) => (float) $m === 25.0);
    }
}
