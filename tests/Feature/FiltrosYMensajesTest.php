<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dos cosas que solo se notan pegándole a la API como lo hace un cliente
 * HTTP de verdad: los filtros `?flag=true` y el idioma de los mensajes.
 */
class FiltrosYMensajesTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($empresa)->create();

        Cliente::factory()->conCredito(saldo: 150)->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Tienda Que Debe',
        ]);
        Cliente::factory()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Cliente Al Día',
        ]);
    }

    public function test_un_filtro_escrito_como_true_funciona(): void
    {
        // Es lo que manda axios y lo que se escribe en la barra del navegador.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/clientes?con_saldo=true')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Tienda Que Debe');
    }

    public function test_un_filtro_escrito_como_false_no_filtra(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/clientes?con_saldo=false')
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_el_uno_y_el_cero_siguen_funcionando(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/clientes?con_saldo=1')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_un_filtro_con_basura_se_rechaza(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->getJson('/api/v1/clientes?con_saldo=quizas')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('con_saldo');
    }

    public function test_el_cuerpo_de_la_peticion_no_se_toca(): void
    {
        // Si alguien se llama «true», su nombre debe guardarse tal cual.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/clientes', ['nombre' => 'true', 'tipo' => 'casa'])
            ->assertCreated()
            ->assertJsonPath('data.nombre', 'true');
    }

    public function test_los_mensajes_de_validacion_salen_en_espanol(): void
    {
        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/clientes', ['tipo' => 'marciano'])
            ->assertUnprocessable();

        $this->assertSame('Falta el nombre.', $respuesta->json('errors.nombre.0'));
        $this->assertSame('El tipo no es una opción válida.', $respuesta->json('errors.tipo.0'));
    }

    public function test_el_limite_de_credito_que_falta_se_explica_como_falta(): void
    {
        // Antes decía «debe ser un número», que no ayuda a entender qué hacer.
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/clientes', [
                'nombre' => 'Tienda Nueva',
                'tipo' => 'tienda',
                'permite_credito' => true,
            ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.limite_credito.0',
                'Si le autoriza crédito, indique hasta cuánto puede deberle.',
            );
    }

    public function test_el_alta_devuelve_el_cliente_listo_para_la_pantalla(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->postJson('/api/v1/clientes', ['nombre' => 'Familia Morales', 'tipo' => 'casa'])
            ->assertCreated()
            ->assertJsonPath('data.credito.disponible', 0)
            ->assertJsonPath('data.credito.saldo', '0.00');
    }
}
