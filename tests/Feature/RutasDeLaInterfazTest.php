<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Toda la interfaz es una sola aplicación de Vue: Laravel sirve el mismo
 * documento para cualquier ruta del navegador y deja /api en paz.
 */
class RutasDeLaInterfazTest extends TestCase
{
    use RefreshDatabase;

    public static function rutasDeLaInterfaz(): array
    {
        return [
            'inicio' => ['/'],
            'entrar' => ['/entrar'],
            'un módulo' => ['/clientes'],
            'una ficha' => ['/clientes/5'],
            'una ruta anidada' => ['/rutas/jornada/3'],
        ];
    }

    #[DataProvider('rutasDeLaInterfaz')]
    public function test_la_interfaz_se_sirve_en_cualquier_ruta(string $ruta): void
    {
        $this->get($ruta)
            ->assertOk()
            ->assertSee('id="app"', false)
            ->assertSee('AquaGestión', false);
    }

    public function test_las_rutas_de_la_api_no_quedan_atrapadas_por_la_interfaz(): void
    {
        // Si el comodín se las tragara, devolverían el HTML con un 200.
        $this->getJson('/api/v1/inicio')->assertUnauthorized();
        $this->getJson('/api/v1/clientes')->assertUnauthorized();
    }

    public function test_sin_sesion_la_api_no_devuelve_html_ni_revienta(): void
    {
        // Un navegador que abra una URL de la API a mano, sin cabecera JSON.
        $this->get('/api/v1/inicio')->assertUnauthorized();
    }
}
