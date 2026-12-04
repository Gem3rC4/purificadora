<?php

namespace App\Services\Caja;

use App\Exceptions\ReglaDeNegocio;
use App\Models\CorteCaja;
use App\Models\DescuentoEmpleado;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cierra la caja del mostrador y resuelve la diferencia.
 *
 * Igual que en la ruta: si falta dinero hay que decir qué se hace con
 * él. Un faltante sin explicación es el que se repite al mes siguiente.
 */
class CerrarCorteCaja
{
    public function __construct(private readonly RecalcularCorteCaja $recalcular) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function __invoke(CorteCaja $corte, array $datos, User $usuario): CorteCaja
    {
        return DB::transaction(function () use ($corte, $datos, $usuario) {
            $corte->refresh();

            if ($corte->estaCerrada()) {
                throw new ReglaDeNegocio('Esta caja ya estaba cerrada.');
            }

            if ($corte->conteo()->count() === 0 && ! $corte->monto_contado) {
                throw new ReglaDeNegocio(
                    'Antes de cerrar hay que contar el efectivo de la gaveta.',
                    'conteo',
                );
            }

            ($this->recalcular)($corte);
            $corte->refresh();

            $faltante = round((float) $corte->faltante, 2);
            $resolucion = $this->resolverFaltante($faltante, $datos);

            if ($resolucion === CorteCaja::RESOLUCION_DESCUENTO) {
                $this->descontarAlResponsable($corte, $faltante, $datos, $usuario);
            }

            $corte->fill([
                'estado' => CorteCaja::ESTADO_CERRADA,
                'resolucion_faltante' => $resolucion,
                'responsable_id' => $datos['responsable_id'] ?? null,
                'nota_cierre' => $datos['nota_cierre'] ?? null,
                'cerrada_por' => $usuario->id,
                'cerrada_at' => now(),
            ])->save();

            return $corte->load('conteo', 'responsable', 'cerradaPor');
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function resolverFaltante(float $faltante, array $datos): ?string
    {
        // Sin diferencia no hay nada que decidir.
        if (abs($faltante) < 0.01) {
            return null;
        }

        // Si sobró dinero no se le cobra a nadie; queda la nota.
        if ($faltante < 0) {
            if (blank($datos['nota_cierre'] ?? null)) {
                throw new ReglaDeNegocio(
                    'Sobra dinero en la caja. Escriba de dónde salió antes de cerrar.',
                    'nota_cierre',
                );
            }

            return null;
        }

        $resolucion = $datos['resolucion_faltante'] ?? null;

        $permitidas = [CorteCaja::RESOLUCION_DESCUENTO, CorteCaja::RESOLUCION_PERDIDA];

        if (! in_array($resolucion, $permitidas, true)) {
            $monto = number_format($faltante, 2);

            throw new ReglaDeNegocio(
                "Faltan Q {$monto}. Indique si se le descuentan a quien atendió o se asumen como pérdida.",
                'resolucion_faltante',
            );
        }

        if ($resolucion === CorteCaja::RESOLUCION_DESCUENTO && blank($datos['responsable_id'] ?? null)) {
            throw new ReglaDeNegocio(
                'Diga a quién se le descuenta el faltante.',
                'responsable_id',
            );
        }

        if ($resolucion === CorteCaja::RESOLUCION_PERDIDA && blank($datos['nota_cierre'] ?? null)) {
            throw new ReglaDeNegocio(
                'Para cerrar un faltante como pérdida justificada hay que escribir el motivo.',
                'nota_cierre',
            );
        }

        return $resolucion;
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function descontarAlResponsable(CorteCaja $corte, float $faltante, array $datos, User $usuario): void
    {
        DescuentoEmpleado::create([
            'empresa_id' => $corte->empresa_id,
            'empleado_id' => $datos['responsable_id'],
            'fecha' => $corte->fecha,
            'tipo' => DescuentoEmpleado::TIPO_FALTANTE,
            'concepto' => 'Faltante de la caja del '.$corte->fecha->format('d/m/Y'),
            'monto' => $faltante,
            'estado' => 'pendiente',
            'registrado_por' => $usuario->id,
            'nota' => $datos['nota_cierre'] ?? null,
        ]);
    }
}
