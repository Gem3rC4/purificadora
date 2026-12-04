<?php

namespace App\Providers;

use App\Observers\AnotarEnBitacora;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurarLimitesDePeticiones();
        $this->vigilarLosCatalogos();
    }

    /**
     * Deja anotado en la bitácora quién cambia los catálogos.
     *
     * Se registra aquí y no modelo por modelo para que la lista de lo
     * que se vigila se lea de un vistazo en un solo lugar.
     */
    private function vigilarLosCatalogos(): void
    {
        foreach (array_keys(AnotarEnBitacora::VIGILADOS) as $modelo) {
            $modelo::observe(AnotarEnBitacora::class);
        }
    }

    /**
     * Freno de peticiones de la API.
     *
     * El sistema es multiempresa y vive en un solo servidor: sin tope, un
     * bucle de reintento en la app de un repartidor podría dejar sin
     * servicio a las demás purificadoras. El límite es holgado para que una
     * sincronización normal al recuperar señal no se tope con él.
     */
    private function configurarLimitesDePeticiones(): void
    {
        RateLimiter::for('api', function (Request $request) {
            return $request->user()
                ? Limit::perMinute(300)->by('usuario:'.$request->user()->id)
                : Limit::perMinute(30)->by('ip:'.$request->ip());
        });
    }
}
