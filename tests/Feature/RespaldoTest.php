<?php

namespace Tests\Feature;

use App\Models\Cliente;
use App\Models\Empresa;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * La copia de la base de datos.
 *
 * Lo que se perdería sin ella no es la aplicación, sino la cartera: quién
 * le debe cuánto y cuántos garrafones tiene prestados cada cliente.
 */
class RespaldoTest extends TestCase
{
    /*
     * Truncado y no transacción: pg_dump entra por su propia conexión y
     * no vería lo que una transacción sin confirmar tiene en el aire.
     */
    use DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    private function archivos(): array
    {
        return Storage::disk('local')->files('respaldos');
    }

    public function test_el_respaldo_guarda_un_archivo_comprimido(): void
    {
        $this->artisan('respaldo:crear')->assertSuccessful()->run();

        $archivos = $this->archivos();

        $this->assertCount(1, $archivos);
        $this->assertStringEndsWith('.sql.gz', $archivos[0]);
        $this->assertMatchesRegularExpression(
            '#respaldos/aguagestion-\d{4}-\d{2}-\d{2}-\d{4}\.sql\.gz#',
            $archivos[0],
        );
    }

    public function test_el_respaldo_trae_de_verdad_los_datos(): void
    {
        $empresa = Empresa::factory()->create(['nombre' => 'Purificadora Agua Viva']);
        Cliente::factory()->create([
            'empresa_id' => $empresa->id,
            'nombre' => 'Tienda Doña Rosa',
        ]);

        $this->artisan('respaldo:crear')->assertSuccessful()->run();

        $contenido = gzdecode(Storage::disk('local')->get($this->archivos()[0]));

        // Un respaldo que se guarda pero sale vacío es peor que no tenerlo,
        // porque nadie se da cuenta hasta el día que hace falta.
        $this->assertStringContainsString('COPY public.clientes', $contenido);
        $this->assertStringContainsString('Tienda Doña Rosa', $contenido);
        $this->assertStringContainsString('Purificadora Agua Viva', $contenido);
        $this->assertStringContainsString('CREATE TABLE public.movimientos_credito', $contenido);
    }

    public function test_los_respaldos_viejos_se_van_borrando(): void
    {
        // En un disco lleno dejan de escribirse justo cuando más harían falta.
        foreach (range(1, 6) as $dia) {
            Storage::disk('local')->put(
                sprintf('respaldos/aguagestion-2026-11-%02d-2330.sql.gz', $dia),
                'viejo',
            );
        }

        $this->artisan('respaldo:crear', ['--conservar' => 3])->assertSuccessful()->run();

        $archivos = $this->archivos();

        $this->assertCount(3, $archivos);

        // Se queda el de hoy y los dos más recientes; los de noviembre 1 a 4 se van.
        $this->assertStringContainsString(now()->format('Y-m-d'), implode(' ', $archivos));
        $this->assertStringNotContainsString('2026-11-01', implode(' ', $archivos));
    }

    public function test_conservar_cero_no_borra_nada(): void
    {
        Storage::disk('local')->put('respaldos/aguagestion-2020-01-01-2330.sql.gz', 'viejo');

        $this->artisan('respaldo:crear', ['--conservar' => 0])->assertSuccessful()->run();

        $this->assertCount(2, $this->archivos());
    }
}
