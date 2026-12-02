<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\JornadaRuta;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * La pantalla de cuadre se repinta con lo que devuelve cada operación.
 * Si una respuesta trajera menos relaciones que otra, al guardar el
 * regreso desaparecerían las entregas de la ruta.
 */
class RespuestaDeJornadaTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    private JornadaRuta $jornada;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();

        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $this->empresa->id,
            'precio_base' => 15,
            'existencia' => 500,
        ]);

        $this->jornada = JornadaRuta::findOrFail(
            $this->actingAs($this->admin, 'sanctum')
                ->postJson(route('api.v1.jornadas.store'), [
                    'ruta_id' => Ruta::factory()->create(['empresa_id' => $this->empresa->id])->id,
                    'repartidor_id' => Empleado::factory()->create(['empresa_id' => $this->empresa->id])->id,
                    'carga' => [['producto_id' => $garrafon->id, 'cantidad' => 90]],
                ])->assertCreated()->json('data.id'),
        );

        $this->actingAs($this->admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_RUTA,
                'jornada_ruta_id' => $this->jornada->id,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $garrafon->id, 'cantidad' => 72]],
            ])->assertCreated();
    }

    public static function operaciones(): array
    {
        return [
            'registrar el regreso' => ['regreso'],
            'cerrar la ruta' => ['cerrar'],
        ];
    }

    #[DataProvider('operaciones')]
    public function test_toda_operacion_devuelve_la_jornada_completa(string $operacion): void
    {
        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $this->jornada), [
                'regreso' => [],
                'conteo' => [['denominacion' => 100, 'cantidad' => 10]],
            ])->assertOk();

        if ($operacion === 'cerrar') {
            $respuesta = $this->actingAs($this->admin, 'sanctum')
                ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                    'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
                ])->assertOk();
        }

        $respuesta
            ->assertJsonCount(1, 'data.ventas')
            ->assertJsonCount(1, 'data.carga')
            ->assertJsonCount(1, 'data.conteo_efectivo')
            ->assertJsonPath('data.ventas.0.total', '1080.00');

        $this->assertNotNull($respuesta->json('data.ruta.nombre'));
        $this->assertNotNull($respuesta->json('data.repartidor.nombre'));
    }

    public function test_reabrir_tambien_devuelve_la_jornada_completa(): void
    {
        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.regreso', $this->jornada), [
                'regreso' => [],
                'conteo' => [['denominacion' => 100, 'cantidad' => 10]],
            ])->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.cerrar', $this->jornada), [
                'resolucion_faltante' => JornadaRuta::RESOLUCION_DESCUENTO,
            ])->assertOk();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.reabrir', $this->jornada), ['motivo' => 'Apareció el dinero'])
            ->assertOk()
            ->assertJsonCount(1, 'data.ventas')
            ->assertJsonPath('data.estado', JornadaRuta::ESTADO_EN_CUADRE);
    }

    public function test_la_recarga_tambien_devuelve_la_jornada_completa(): void
    {
        $garrafon = Producto::withoutGlobalScopes()->where('empresa_id', $this->empresa->id)->firstOrFail();

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.jornadas.recargar', $this->jornada), [
                'carga' => [['producto_id' => $garrafon->id, 'cantidad' => 30]],
            ])
            ->assertOk()
            ->assertJsonCount(1, 'data.ventas')
            ->assertJsonPath('data.garrafones.cargados', 120);
    }
}
