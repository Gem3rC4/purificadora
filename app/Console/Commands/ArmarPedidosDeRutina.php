<?php

namespace App\Console\Commands;

use App\Models\Empresa;
use App\Models\Scopes\EmpresaScope;
use App\Services\Pedidos\GenerarPedidosDeRutina;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * Los pedidos de rutina del día, para todas las purificadoras.
 *
 * Va por empresa a propósito: el filtro por empresa de los modelos
 * exige un contexto, y fuera de una petición no hay sesión que lo diga.
 */
class ArmarPedidosDeRutina extends Command
{
    protected $signature = 'pedidos:rutina {--fecha= : El día para el que se arman (hoy por omisión)}';

    protected $description = 'Arma los pedidos de los clientes que tienen rutina para hoy';

    public function handle(GenerarPedidosDeRutina $generar): int
    {
        $fecha = $this->option('fecha') ? Carbon::parse($this->option('fecha')) : today();
        $total = 0;

        foreach (Empresa::withoutGlobalScopes()->where('activo', true)->get() as $empresa) {
            $armados = EmpresaScope::paraEmpresa(
                $empresa->id,
                fn () => $generar($fecha),
            );

            if ($armados > 0) {
                $this->components->info("{$empresa->nombre}: {$armados} pedido(s)");
            }

            $total += $armados;
        }

        $this->components->info("Se armaron {$total} pedidos para el ".$fecha->toDateString());

        return self::SUCCESS;
    }
}
