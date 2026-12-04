<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * El cliente que deja de comprar se pierde en silencio: nadie lo echa
 * de menos hasta que pasan meses. Esto es lo que lo saca a la luz.
 */
class ClientesDormidosTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private Producto $garrafon;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
        $this->garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 1000,
        ]);
    }

    private function cliente(array $atributos = []): Cliente
    {
        return Cliente::factory()->create([...$atributos, 'empresa_id' => $this->empresa->id]);
    }

    private function venderle(Cliente $cliente, string $cuando): Venta
    {
        $venta = Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => $cuando,
            'estado' => Venta::ESTADO_ACTIVA,
        ]);

        $venta->items()->create([
            'producto_id' => $this->garrafon->id,
            'cantidad' => 2,
            'precio_unitario' => 15,
            'costo_unitario' => 5,
            'descuento' => 0,
            'importe' => 30,
        ]);

        return $venta;
    }

    private function dormidos(int $dias = 30): TestResponse
    {
        return $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index', ['sin_comprar_dias' => $dias]));
    }

    public function test_sale_el_que_no_compra_desde_hace_mas_de_un_mes(): void
    {
        $perdido = $this->cliente(['nombre' => 'Doña Ana']);
        $this->venderle($perdido, now()->subDays(45)->toDateTimeString());

        $fiel = $this->cliente(['nombre' => 'Tienda El Sol']);
        $this->venderle($fiel, now()->subDays(3)->toDateTimeString());

        $this->dormidos()
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.nombre', 'Doña Ana')
            ->assertJsonPath('data.0.dias_sin_comprar', 45);
    }

    public function test_el_que_nunca_compro_pero_acaba_de_darse_de_alta_no_cuenta(): void
    {
        $this->cliente(['nombre' => 'Recién anotado', 'created_at' => now()->subDays(2)]);

        $this->dormidos()->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_el_que_nunca_compro_y_lleva_meses_anotado_si_cuenta(): void
    {
        $this->cliente(['nombre' => 'Nunca pidió', 'created_at' => now()->subDays(90)]);

        $this->dormidos()
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.ultima_compra', null)
            ->assertJsonPath('data.0.dias_sin_comprar', null);
    }

    public function test_una_venta_anulada_no_lo_salva(): void
    {
        $cliente = $this->cliente(['created_at' => now()->subDays(90)]);
        $this->venderle($cliente, now()->subDays(60)->toDateTimeString());

        $reciente = $this->venderle($cliente, now()->subDay()->toDateTimeString());
        $reciente->update(['estado' => Venta::ESTADO_ANULADA]);

        $this->dormidos()->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_el_cliente_inactivo_no_estorba_la_lista(): void
    {
        $cliente = $this->cliente(['activo' => false, 'created_at' => now()->subDays(90)]);
        $this->venderle($cliente, now()->subDays(80)->toDateTimeString());

        $this->dormidos()->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_el_inicio_avisa_cuantos_clientes_se_estan_perdiendo(): void
    {
        $uno = $this->cliente(['created_at' => now()->subDays(90)]);
        $this->venderle($uno, now()->subDays(50)->toDateTimeString());

        $dos = $this->cliente(['created_at' => now()->subDays(90)]);
        $this->venderle($dos, now()->subDays(40)->toDateTimeString());

        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.inicio'))
            ->assertOk();

        $alerta = collect($respuesta->json('data.alertas'))
            ->firstWhere('tipo', 'clientes_dormidos');

        $this->assertNotNull($alerta);
        $this->assertStringContainsString('2 clientes no compran', $alerta['titulo']);
        $this->assertSame('/clientes?sin_comprar=30', $alerta['ir_a']);
    }

    public function test_el_que_nunca_compro_dice_nunca_y_no_cero_dias(): void
    {
        // Antes el campo se omitía por ser nulo y la pantalla lo leía
        // como «hace 0 días», es decir, como si hubiera comprado hoy.
        $this->cliente(['created_at' => now()->subDays(90)]);

        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk();

        $this->assertArrayHasKey('dias_sin_comprar', $respuesta->json('data.0'));
        $this->assertNull($respuesta->json('data.0.dias_sin_comprar'));
    }

    public function test_un_solo_cliente_dormido_se_dice_en_singular(): void
    {
        $uno = $this->cliente(['created_at' => now()->subDays(90)]);
        $this->venderle($uno, now()->subDays(50)->toDateTimeString());

        $alerta = collect(
            $this->actingAs($this->admin, 'sanctum')
                ->getJson(route('api.v1.inicio'))
                ->json('data.alertas'),
        )->firstWhere('tipo', 'clientes_dormidos');

        $this->assertSame('Un cliente no compra hace +30 días', $alerta['titulo']);
    }

    public function test_la_lista_normal_tambien_dice_cuando_compro_por_ultima_vez(): void
    {
        $cliente = $this->cliente();
        $this->venderle($cliente, now()->subDays(5)->toDateTimeString());

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.clientes.index'))
            ->assertOk()
            ->assertJsonPath('data.0.dias_sin_comprar', 5);
    }
}
