<?php

namespace App\Services\Planilla;

use App\Models\Asistencia;
use App\Models\Empleado;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Cuántos días de sueldo le tocan a alguien en un periodo.
 *
 * El sueldo se guarda por mes, así que hay que repartirlo. Se usa la
 * cuenta de siempre: el mes vale 30 días, llueva o truene. Febrero
 * completo se paga igual que enero, y media quincena de febrero paga
 * los días que de verdad pasaron.
 *
 * De esos días se descuentan los que no se le pagan —una falta sin
 * goce, un permiso sin sueldo, una suspensión del IGSS—, y solo si
 * caen en un día que le tocaba trabajar: faltar el día que uno
 * descansa no es faltar.
 */
class ContarDiasDeSueldo
{
    /** El mes vale 30 días para efectos de sueldo. */
    public const DIAS_DEL_MES = 30;

    /**
     * @param  Collection<int, Asistencia>|null  $asistencias  las del empleado en el periodo, si ya se trajeron
     * @param  list<string>  $asuetos  las fechas de asueto del periodo (Y-m-d)
     * @return array{dias: int, no_pagados: int, dias_de_trabajo: int, dias_de_asueto: int, dias_pagados: int}
     */
    public function __invoke(
        Empleado $empleado,
        Carbon $desde,
        Carbon $hasta,
        ?Collection $asistencias = null,
        array $asuetos = [],
    ): array {
        $desde = $desde->copy()->startOfDay();
        $hasta = $hasta->copy()->startOfDay();

        // Antes de entrar y después de irse no se le paga nada.
        if ($empleado->fecha_ingreso && $empleado->fecha_ingreso->greaterThan($desde)) {
            $desde = $empleado->fecha_ingreso->copy()->startOfDay();
        }

        if ($empleado->fecha_baja && $empleado->fecha_baja->lessThan($hasta)) {
            $hasta = $empleado->fecha_baja->copy()->startOfDay();
        }

        if ($desde->greaterThan($hasta)) {
            return [
                'dias' => 0,
                'no_pagados' => 0,
                'dias_de_trabajo' => 0,
                'dias_de_asueto' => 0,
                'dias_pagados' => 0,
            ];
        }

        $dias = $this->diasDelPeriodo($desde, $hasta);
        $diasDeTrabajo = $this->diasDeTrabajo($empleado, $desde, $hasta);

        /*
         * El asueto que cae en un día de trabajo no se le puede contar
         * como día que le tocaba venir: si no se descuenta, la pantalla
         * dice «vino 25 de 26» por un día que la purificadora cerró.
         */
        $diasDeAsueto = $this->diasDeAsueto($empleado, $desde, $hasta, $asuetos);
        $diasDeTrabajo = max($diasDeTrabajo - $diasDeAsueto, 0);

        $asistencias ??= $empleado->asistencias()
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->get();

        $noPagados = $asistencias
            ->filter(fn (Asistencia $a) => ! $a->se_paga)
            ->filter(fn (Asistencia $a) => $a->fecha->betweenIncluded($desde, $hasta))
            // Faltar el día que uno descansa no le quita el sueldo.
            ->filter(fn (Asistencia $a) => $empleado->leTocaTrabajar($a->fecha))
            ->count();

        return [
            'dias' => $dias,
            'no_pagados' => $noPagados,
            'dias_de_trabajo' => $diasDeTrabajo,
            'dias_de_asueto' => $diasDeAsueto,
            'dias_pagados' => max($dias - $noPagados, 0),
        ];
    }

    /**
     * Cuántos asuetos del periodo le caen en día de trabajo.
     *
     * @param  list<string>  $asuetos
     */
    private function diasDeAsueto(Empleado $empleado, Carbon $desde, Carbon $hasta, array $asuetos): int
    {
        if ($asuetos === []) {
            return 0;
        }

        $suyos = $empleado->diasQueTrabaja();
        $cuantos = 0;

        foreach (array_unique($asuetos) as $fecha) {
            $dia = Carbon::parse($fecha)->startOfDay();

            if (! $dia->betweenIncluded($desde, $hasta)) {
                continue;
            }

            if (in_array($dia->dayOfWeekIso, $suyos, true)) {
                $cuantos++;
            }
        }

        return $cuantos;
    }

    /**
     * Los días que vale el periodo.
     *
     * Un mes entero vale 30 aunque tenga 28 o 31; un pedazo de mes vale
     * los días que tiene. Así la quincena del 1 al 15 vale 15 y el mes
     * completo vale 30, que es lo que el empleado espera ver.
     */
    private function diasDelPeriodo(Carbon $desde, Carbon $hasta): int
    {
        $total = 0;
        $mes = $desde->copy()->startOfMonth();

        while ($mes->lessThanOrEqualTo($hasta)) {
            $inicio = $desde->greaterThan($mes) ? $desde : $mes;
            $finDelMes = $mes->copy()->endOfMonth()->startOfDay();
            $fin = $hasta->lessThan($finDelMes) ? $hasta : $finDelMes;

            if (! $inicio->greaterThan($fin)) {
                $total += $inicio->equalTo($mes) && $fin->equalTo($finDelMes)
                    ? self::DIAS_DEL_MES
                    : (int) $inicio->diffInDays($fin) + 1;
            }

            $mes->addMonthNoOverflow();
        }

        return $total;
    }

    /** Cuántos días de los del periodo le tocaba venir a trabajar. */
    private function diasDeTrabajo(Empleado $empleado, Carbon $desde, Carbon $hasta): int
    {
        $suyos = $empleado->diasQueTrabaja();
        $cuantos = 0;

        for ($dia = $desde->copy(); $dia->lessThanOrEqualTo($hasta); $dia->addDay()) {
            if (in_array($dia->dayOfWeekIso, $suyos, true)) {
                $cuantos++;
            }
        }

        return $cuantos;
    }
}
