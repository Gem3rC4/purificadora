<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Models\Empresa;
use App\Models\Producto;
use App\Models\Ruta;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * El sistema trabaja en la hora de Guatemala.
 *
 * Con UTC, a partir de las seis de la tarde el servidor daba por
 * empezado el día siguiente: una purificadora que cierra a las siete
 * veía su pantalla de inicio en cero y sus rutas abiertas desaparecían.
 */
class HoraDeGuatemalaTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_aplicacion_corre_en_la_hora_de_guatemala(): void
    {
        $this->assertSame('America/Guatemala', config('app.timezone'));
    }

    public function test_a_las_siete_de_la_noche_sigue_siendo_el_mismo_dia(): void
    {
        // Las 19:00 del 2 de diciembre en Guatemala son las 01:00 del 3 en UTC.
        Carbon::setTestNow(Carbon::parse('2026-12-02 19:00', 'America/Guatemala'));

        $this->assertSame('2026-12-02', today()->toDateString());

        Carbon::setTestNow();
    }

    public function test_una_venta_de_la_noche_cuenta_para_ese_dia(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 18:30', 'America/Guatemala'));

        $empresa = Empresa::factory()->create();
        $admin = User::factory()->admin()->deEmpresa($empresa)->create();
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $empresa->id,
            'precio_base' => 15,
            'existencia' => 100,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson(route('api.v1.ventas.store'), [
                'canal' => Venta::CANAL_PLANTA,
                'forma_pago' => Venta::PAGO_CONTADO,
                'items' => [['producto_id' => $garrafon->id, 'cantidad' => 10]],
            ])->assertCreated();

        // Antes, esta venta de las 18:30 caía en el día siguiente y la
        // pantalla de inicio amanecía en cero a media tarde.
        $this->actingAs($admin, 'sanctum')
            ->getJson(route('api.v1.inicio'))
            ->assertOk()
            ->assertJsonPath('data.fecha', '2026-12-02')
            ->assertJsonPath('data.indicadores.ventas_de_hoy.total', 150);

        Carbon::setTestNow();
    }

    public function test_una_ruta_abierta_de_noche_sigue_siendo_de_hoy(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-02 18:45', 'America/Guatemala'));

        $empresa = Empresa::factory()->create();
        $admin = User::factory()->admin()->deEmpresa($empresa)->create();
        $garrafon = Producto::factory()->garrafon()->create([
            'empresa_id' => $empresa->id,
            'existencia' => 500,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->postJson(route('api.v1.jornadas.store'), [
                'ruta_id' => Ruta::factory()->create(['empresa_id' => $empresa->id])->id,
                'repartidor_id' => Empleado::factory()->create(['empresa_id' => $empresa->id])->id,
                'carga' => [['producto_id' => $garrafon->id, 'cantidad' => 50]],
            ])->assertCreated();

        // El listado del día tiene que seguir enseñándola.
        $this->actingAs($admin, 'sanctum')
            ->getJson(route('api.v1.jornadas.index'))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.fecha', fn ($fecha) => str_starts_with($fecha, '2026-12-02'));

        Carbon::setTestNow();
    }
}
