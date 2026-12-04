<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Gasto;
use App\Models\Proveedor;
use App\Models\User;
use App\Models\Venta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sacar los datos para el contador, y encontrar un documento suelto.
 *
 * Con tres meses de historia, filtrar por fecha ya no alcanza: la gente
 * busca «el recibo de la gasolinera» o «la venta de doña Marta».
 */
class ExportarYBuscarTest extends TestCase
{
    use RefreshDatabase;

    private Empresa $empresa;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->empresa = Empresa::factory()->create();
        $this->admin = User::factory()->admin()->deEmpresa($this->empresa)->create();
    }

    public function test_los_gastos_salen_en_una_hoja_que_abre_excel(): void
    {
        $combustible = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Combustible',
        ]);

        Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'categoria_gasto_id' => $combustible->id,
            'fecha' => today(),
            'descripcion' => 'Diésel del camión',
            'proveedor_id' => $this->proveedor('Gasolinera El Cruce')->id,
            'monto' => 150.50,
        ]);

        $respuesta = $this->actingAs($this->admin, 'sanctum')
            ->get(route('api.v1.exportar.gastos', [
                'desde' => today()->toDateString(),
                'hasta' => today()->toDateString(),
            ]))
            ->assertOk();

        $csv = $respuesta->streamedContent();

        // Sin la marca del principio, Excel enseña «GarrafÃ³n».
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Diésel del camión', $csv);
        $this->assertStringContainsString('Gasolinera El Cruce', $csv);
        // El monto va sin separador de miles para que Excel lo sume.
        $this->assertStringContainsString('150.50', $csv);
    }

    public function test_la_hoja_de_ventas_no_trae_las_de_otra_purificadora(): void
    {
        $otra = Empresa::factory()->create();
        $ajena = Cliente::factory()->create(['empresa_id' => $otra->id, 'nombre' => 'Cliente Ajeno']);

        Venta::factory()->create([
            'empresa_id' => $otra->id,
            'cliente_id' => $ajena->id,
            'fecha_hora' => now(),
            'total' => 500,
        ]);

        $csv = $this->actingAs($this->admin, 'sanctum')
            ->get(route('api.v1.exportar.ventas', [
                'desde' => today()->toDateString(),
                'hasta' => today()->toDateString(),
            ]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringNotContainsString('Cliente Ajeno', $csv);
    }

    public function test_el_mostrador_no_se_lleva_los_datos_en_un_archivo(): void
    {
        $mostrador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($mostrador, 'sanctum')
            ->getJson(route('api.v1.exportar.ventas'))
            ->assertForbidden();
    }

    /** A quién se le compró, ya del catálogo y no escrito a mano. */
    private function proveedor(string $nombre): Proveedor
    {
        return Proveedor::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => $nombre,
        ]);
    }

    public function test_se_busca_el_recibo_de_la_gasolinera(): void
    {
        Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'fecha' => today(),
            'descripcion' => 'Diésel del camión',
            'proveedor_id' => $this->proveedor('Gasolinera El Cruce')->id,
        ]);

        Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'fecha' => today(),
            'descripcion' => 'Recibo de luz',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.gastos.index', ['buscar' => 'gasolinera']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.descripcion', 'Diésel del camión');
    }

    public function test_la_busqueda_de_gastos_no_distingue_acentos(): void
    {
        Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'fecha' => today(),
            'descripcion' => 'Diésel del camión',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.gastos.index', ['buscar' => 'diesel']))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_se_busca_la_venta_de_dona_marta(): void
    {
        $marta = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Doña Marta',
        ]);

        Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $marta->id,
            'numero' => 'VTA-0012',
            'fecha_hora' => now(),
        ]);

        Venta::factory()->create([
            'empresa_id' => $this->empresa->id,
            'numero' => 'VTA-0013',
            'fecha_hora' => now(),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.ventas.index', ['buscar' => 'marta']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.numero', 'VTA-0012');

        // Y también por el número, que es lo que trae el cliente apuntado.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.ventas.index', ['buscar' => 'VTA-0013']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.numero', 'VTA-0013');
    }
}
