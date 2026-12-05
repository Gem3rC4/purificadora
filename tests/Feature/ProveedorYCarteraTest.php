<?php

namespace Tests\Feature;

use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empresa;
use App\Models\Gasto;
use App\Models\MovimientoCredito;
use App\Models\Proveedor;
use App\Models\Ruta;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Dos listas que se imprimen: la de quién debe y la de a quién se le
 * compra.
 *
 * La primera se lleva en la mano para salir a cobrar; la segunda se
 * mira antes de pedirle rebaja al proveedor.
 */
class ProveedorYCarteraTest extends TestCase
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

    private function deudor(string $nombre, float $saldo, ?int $diasDeAtraso = null): Cliente
    {
        $cliente = Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => $nombre,
            'saldo_credito' => $saldo,
        ]);

        MovimientoCredito::create([
            'empresa_id' => $this->empresa->id,
            'cliente_id' => $cliente->id,
            'fecha_hora' => now()->subDays(($diasDeAtraso ?? 0) + 15),
            'tipo' => MovimientoCredito::TIPO_CARGO,
            'monto' => $saldo,
            'saldo_anterior' => 0,
            'saldo_nuevo' => $saldo,
            'saldo_pendiente' => $saldo,
            'fecha_vencimiento' => $diasDeAtraso === null
                ? today()->addDays(10)
                : today()->subDays($diasDeAtraso),
            'concepto' => 'Venta al crédito',
            'registrado_por' => $this->admin->id,
        ]);

        return $cliente;
    }

    public function test_la_cartera_sale_en_una_hoja_que_abre_excel(): void
    {
        $this->deudor('Tienda Doña Rosa', 450, diasDeAtraso: 12);
        $this->deudor('Familia Morales', 80);

        $csv = $this->actingAs($this->admin, 'sanctum')
            ->get(route('api.v1.exportar.cartera'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Tienda Doña Rosa', $csv);
        $this->assertStringContainsString('Familia Morales', $csv);
        $this->assertStringContainsString('450.00', $csv);
        // El atraso del cargo más viejo, que es el que se reclama.
        $this->assertStringContainsString('12', $csv);
    }

    public function test_la_cartera_puede_traer_solo_a_los_que_ya_se_atrasaron(): void
    {
        $this->deudor('Tienda Doña Rosa', 450, diasDeAtraso: 12);
        $this->deudor('Familia Morales', 80);

        $csv = $this->actingAs($this->admin, 'sanctum')
            ->get(route('api.v1.exportar.cartera', ['solo_vencidos' => 1]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Tienda Doña Rosa', $csv);
        $this->assertStringNotContainsString('Familia Morales', $csv);
    }

    public function test_la_cartera_se_puede_sacar_de_una_sola_ruta(): void
    {
        $ruta = Ruta::factory()->create(['empresa_id' => $this->empresa->id, 'nombre' => 'Ruta 1']);

        $this->deudor('Tienda Doña Rosa', 450)->update(['ruta_id' => $ruta->id]);
        $this->deudor('Familia Morales', 80);

        $csv = $this->actingAs($this->admin, 'sanctum')
            ->get(route('api.v1.exportar.cartera', ['ruta_id' => $ruta->id]))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('Tienda Doña Rosa', $csv);
        $this->assertStringNotContainsString('Familia Morales', $csv);
    }

    public function test_el_que_no_debe_nada_no_aparece_en_la_cartera(): void
    {
        Cliente::factory()->create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Colegio San José',
            'saldo_credito' => 0,
        ]);

        $csv = $this->actingAs($this->admin, 'sanctum')
            ->get(route('api.v1.exportar.cartera'))
            ->assertOk()
            ->streamedContent();

        $this->assertStringNotContainsString('Colegio San José', $csv);
    }

    public function test_el_mostrador_no_se_lleva_la_cartera_en_un_archivo(): void
    {
        $mostrador = User::factory()->operador()->deEmpresa($this->empresa)->create();

        $this->actingAs($mostrador, 'sanctum')
            ->getJson(route('api.v1.exportar.cartera'))
            ->assertForbidden();
    }

    public function test_la_ficha_del_proveedor_trae_todo_lo_que_se_le_ha_comprado(): void
    {
        $proveedor = Proveedor::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Distribuidora El Sol',
        ]);

        $tapones = CategoriaGasto::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Tapones, sellos y etiquetas',
        ]);

        Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $proveedor->id,
            'categoria_gasto_id' => $tapones->id,
            'fecha' => today()->subMonths(2),
            'descripcion' => 'Tapones de marzo',
            'monto' => 1000,
        ]);

        Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $proveedor->id,
            'categoria_gasto_id' => $tapones->id,
            'fecha' => today(),
            'descripcion' => 'Tapones de hoy',
            'monto' => 450,
            'al_credito' => true,
            'forma_pago' => 'credito',
            'fecha_vencimiento' => today()->addDays(15),
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.proveedores.show', $proveedor))
            ->assertOk()
            ->assertJsonPath('data.nombre', 'Distribuidora El Sol')
            ->assertJsonPath('resumen.compras', 2)
            ->assertJsonPath('resumen.total', fn ($m) => (float) $m === 1450.0)
            ->assertJsonPath('resumen.al_credito', fn ($m) => (float) $m === 450.0)
            ->assertJsonPath('resumen.por_pagar', fn ($m) => (float) $m === 450.0)
            ->assertJsonPath('resumen.ultima_compra', today()->toDateString())
            ->assertJsonPath('por_categoria.0.categoria', 'Tapones, sellos y etiquetas')
            ->assertJsonPath('por_categoria.0.total', fn ($m) => (float) $m === 1450.0)
            // La más reciente primero: es la que se anda buscando.
            ->assertJsonPath('compras.0.descripcion', 'Tapones de hoy');
    }

    public function test_lo_abonado_baja_el_saldo_del_proveedor(): void
    {
        $proveedor = Proveedor::create([
            'empresa_id' => $this->empresa->id,
            'nombre' => 'Distribuidora El Sol',
        ]);

        $gasto = Gasto::factory()->create([
            'empresa_id' => $this->empresa->id,
            'proveedor_id' => $proveedor->id,
            'fecha' => today(),
            'monto' => 1000,
            'al_credito' => true,
            'forma_pago' => 'credito',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->putJson(route('api.v1.cuentas-por-pagar.pagar', $gasto), [
                'monto' => 400,
                'forma_pago' => 'transferencia',
            ])
            ->assertOk();

        // Tanto en el listado como en la ficha: se deben 600, no 1,000.
        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.proveedores.index'))
            ->assertOk()
            ->assertJsonPath('data.0.saldo', fn ($m) => (float) $m === 600.0);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.proveedores.show', $proveedor))
            ->assertOk()
            ->assertJsonPath('data.saldo', fn ($m) => (float) $m === 600.0);
    }

    public function test_la_ficha_no_enseña_al_proveedor_de_otra_purificadora(): void
    {
        $ajeno = Proveedor::create([
            'empresa_id' => Empresa::factory()->create()->id,
            'nombre' => 'Proveedor Ajeno',
        ]);

        $this->actingAs($this->admin, 'sanctum')
            ->getJson(route('api.v1.proveedores.show', $ajeno))
            ->assertNotFound();
    }
}
