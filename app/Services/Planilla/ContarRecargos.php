<?php

namespace App\Services\Planilla;

use App\Models\Asistencia;
use App\Models\Asueto;
use App\Models\HoraExtra;
use Illuminate\Support\Collection;

/**
 * Lo que se le paga de más a alguien en un periodo.
 *
 * Son dos cosas y nada más: el asueto que vino a trabajar y las horas
 * que se quedó de más.
 *
 * El domingo no entra. En una purificadora se descansa entre semana y
 * se reparte el domingo, así que para el muchacho de la ruta el
 * domingo es un día corriente como el martes: se le paga su día y
 * nada más. Por eso aquí no hay recargo de séptimo día ni de fin de
 * semana.
 */
class ContarRecargos
{
    /**
     * @param  Collection<int, Asistencia>  $asistencias  las del empleado en el periodo
     * @param  Collection<string, Asueto>  $asuetos  el calendario, por fecha (Y-m-d)
     * @param  Collection<int, HoraExtra>  $horasExtra  las del empleado en el periodo
     * @return array{
     *     asuetos: array{dias: int, monto: float, detalle: list<array{fecha: string, nombre: string, recargo: float, monto: float}>},
     *     horas_extra: array{horas: float, valor_hora: float, monto: float, detalle: list<array{id: int, fecha: string, horas: float, recargo: float, motivo: string|null, monto: float}>},
     *     monto: float,
     * }
     */
    public function __invoke(
        float $salarioDiario,
        Collection $asistencias,
        Collection $asuetos,
        Collection $horasExtra,
    ): array {
        $detalleAsuetos = $asistencias
            ->filter(fn (Asistencia $a) => $a->estado === Asistencia::ASUETO_TRABAJADO)
            ->map(function (Asistencia $a) use ($asuetos, $salarioDiario) {
                $asueto = $asuetos->get($a->fecha->toDateString());
                $recargo = (float) ($asueto?->recargo ?? 2.0);

                /*
                 * El día ya se le paga con el sueldo del mes, así que
                 * aquí solo va lo de más: si el asueto vale doble, se
                 * le agrega un día.
                 */
                return [
                    'fecha' => $a->fecha->toDateString(),
                    'nombre' => $asueto?->nombre ?? 'Asueto',
                    'recargo' => $recargo,
                    'monto' => round($salarioDiario * max($recargo - 1, 0), 2),
                ];
            })
            ->sortBy('fecha')
            ->values();

        $valorHora = round($salarioDiario / HoraExtra::HORAS_DE_JORNADA, 4);

        $detalleHoras = $horasExtra
            ->sortBy('fecha')
            ->map(fn (HoraExtra $h) => [
                'id' => $h->id,
                'fecha' => $h->fecha->toDateString(),
                'horas' => round((float) $h->horas, 2),
                'recargo' => round((float) $h->recargo, 2),
                'motivo' => $h->motivo,
                'monto' => round($valorHora * (float) $h->horas * (float) $h->recargo, 2),
            ])
            ->values();

        $montoAsuetos = round((float) $detalleAsuetos->sum('monto'), 2);
        $montoHoras = round((float) $detalleHoras->sum('monto'), 2);

        return [
            'asuetos' => [
                'dias' => $detalleAsuetos->count(),
                'monto' => $montoAsuetos,
                'detalle' => $detalleAsuetos->all(),
            ],
            'horas_extra' => [
                'horas' => round((float) $detalleHoras->sum('horas'), 2),
                'valor_hora' => round($valorHora, 2),
                'monto' => $montoHoras,
                'detalle' => $detalleHoras->all(),
            ],
            'monto' => round($montoAsuetos + $montoHoras, 2),
        ];
    }
}
