<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * El celular de la ruta anota; no lee los libros.
 *
 * El repartidor tiene que poder vender, cobrar, anotar un pedido y un
 * gasto de combustible sin señal. Lo que no tiene por qué llevar en el
 * bolsillo es la lista de gastos de la purificadora —ahí está el recibo
 * de la luz y lo que se le compró al proveedor—, todas las ventas de
 * mostrador ni la cartera completa.
 *
 * Lo que él vendió y cobró hoy no se pierde: le llega dentro de su
 * propia jornada, que es la única que puede consultar.
 */
class LoQueElCelularNoVeTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $repartidor;

    private User $operador;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->repartidor = User::factory()->repartidor()->deEmpresa($this->empresa)->create();
        $this->operador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $jornada = JornadaRuta::factory()->paraEmpresa($this->empresa)->create();

        Empleado::withoutGlobalScopes()->whereKey($jornada->repartidor_id)
            ->update(['user_id' => $this->repartidor->id]);
    }

    /**
     * @return list<array{0: string}>
     */
    public static function librosDeOficina(): array
    {
        return [
            'la lista de gastos' => ['api.v1.gastos.index'],
            'todas las ventas' => ['api.v1.ventas.index'],
            'todos los abonos' => ['api.v1.cobros.index'],
            'todos los pedidos' => ['api.v1.pedidos.index'],
            'el resumen de la cartera' => ['api.v1.creditos.resumen'],
            'los créditos vencidos' => ['api.v1.creditos.vencidos'],
        ];
    }

    #[DataProvider('librosDeOficina')]
    public function test_el_repartidor_no_lee_los_libros_de_oficina(string $ruta): void
    {
        $this->actingAs($this->repartidor, 'sanctum')
            ->getJson(route($ruta))
            ->assertForbidden();
    }

    #[DataProvider('librosDeOficina')]
    public function test_el_mostrador_si_los_lee(string $ruta): void
    {
        $this->actingAs($this->operador, 'sanctum')
            ->getJson(route($ruta))
            ->assertOk();
    }

    public function test_el_repartidor_sigue_pudiendo_anotar_lo_de_la_calle(): void
    {
        // No se le quitó nada de lo que hace en la ruta: estas rutas
        // existen para él y le contestan con una validación, no con un 403.
        foreach (['api.v1.ventas.store', 'api.v1.cobros.store', 'api.v1.gastos.store', 'api.v1.pedidos.store'] as $ruta) {
            $this->actingAs($this->repartidor, 'sanctum')
                ->postJson(route($ruta), [])
                ->assertUnprocessable();
        }
    }

    public function test_el_repartidor_sigue_viendo_los_catalogos_que_necesita_sin_senal(): void
    {
        foreach (['api.v1.clientes.index', 'api.v1.productos.index', 'api.v1.jornadas.index'] as $ruta) {
            $this->actingAs($this->repartidor, 'sanctum')
                ->getJson(route($ruta))
                ->assertOk();
        }
    }
}
