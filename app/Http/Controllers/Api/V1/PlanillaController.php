<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Models\Asistencia;
use App\Models\Asueto;
use App\Models\DescuentoEmpleado;
use App\Models\Empleado;
use App\Models\HoraExtra;
use App\Models\JornadaRuta;
use App\Models\VisitaRuta;
use App\Services\Planilla\ContarDiasDeSueldo;
use App\Services\Planilla\ContarRecargos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Lo que hay que pagarle a cada quien.
 *
 * El sueldo y la comisión por garrafón ya estaban guardados en la ficha
 * del empleado, y los faltantes de los cuadres se anotaban solos, pero
 * no había dónde verlo junto: el día de pago se sacaba a mano.
 */
class PlanillaController extends Controller
{
    /** Estados en los que puede estar un descuento. */
    private const ESTADOS = ['pendiente', 'aplicado', 'perdonado'];

    public function index(
        Request $request,
        ContarDiasDeSueldo $contarDias,
        ContarRecargos $contarRecargos,
    ): JsonResponse {
        [$desde, $hasta] = $this->periodo($request);

        $empleados = Empleado::query()
            ->with(['usuario', 'horario'])
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();

        // Lo que no se le paga de cada quien: faltas sin goce, permisos
        // sin sueldo, días suspendido por el IGSS.
        $asistencias = Asistencia::query()
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->get()
            ->groupBy('empleado_id');

        // Los garrafones que entregó cada repartidor en el periodo: es
        // sobre lo que se le paga la comisión.
        $garrafonesPorEmpleado = JornadaRuta::query()
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->where('estado', '!=', JornadaRuta::ESTADO_ANULADA)
            ->selectRaw('repartidor_id, SUM(garrafones_vendidos_contado + garrafones_vendidos_credito) as total')
            ->groupBy('repartidor_id')
            ->pluck('total', 'repartidor_id');

        /*
         * Las casas que atendió cada quien. La comisión se paga por
         * garrafón, pero dos repartidores con los mismos garrafones no
         * trabajaron igual si uno pasó por 60 casas y el otro por 25.
         */
        $paradasPorEmpleado = VisitaRuta::query()
            ->join('jornadas_ruta', 'jornadas_ruta.id', '=', 'visitas_ruta.jornada_ruta_id')
            ->whereDate('jornadas_ruta.fecha', '>=', $desde)
            ->whereDate('jornadas_ruta.fecha', '<=', $hasta)
            ->where('jornadas_ruta.estado', '!=', JornadaRuta::ESTADO_ANULADA)
            ->selectRaw(
                'jornadas_ruta.repartidor_id,
                 COUNT(*) as paradas,
                 COUNT(*) FILTER (WHERE visitas_ruta.resultado = ?) as atendidas',
                [VisitaRuta::RESULTADO_VISITADO],
            )
            ->groupBy('jornadas_ruta.repartidor_id')
            ->get()
            ->keyBy('repartidor_id');

        /*
         * Lo que se paga de más: el asueto que alguien vino a trabajar
         * y las horas que se quedó. El domingo no entra: aquí se
         * descansa entre semana y el domingo se reparte, así que es un
         * día como cualquier otro.
         */
        $asuetos = Asueto::query()
            ->where('activo', true)
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->get()
            ->keyBy(fn (Asueto $a) => $a->fecha->toDateString());

        $fechasDeAsueto = $asuetos->keys()->all();

        $horasExtra = HoraExtra::query()
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->get()
            ->groupBy('empleado_id');

        $descuentos = DescuentoEmpleado::query()
            ->with('jornada.ruta')
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->orderBy('fecha')
            ->get()
            ->groupBy('empleado_id');

        $filas = $empleados->map(function (Empleado $empleado) use (
            $garrafonesPorEmpleado,
            $paradasPorEmpleado,
            $descuentos,
            $asistencias,
            $contarDias,
            $contarRecargos,
            $asuetos,
            $fechasDeAsueto,
            $horasExtra,
            $desde,
            $hasta,
        ) {
            $garrafones = (int) ($garrafonesPorEmpleado[$empleado->id] ?? 0);
            $comision = round($garrafones * (float) $empleado->comision_por_garrafon, 2);

            $suyos = $descuentos->get($empleado->id, collect());
            $porCobrar = round((float) $suyos->where('estado', 'pendiente')->sum('monto'), 2);

            /*
             * El sueldo que de verdad le toca.
             *
             * El salario está guardado por mes; aquí se parte en días y
             * se le quitan los que no se le pagan. Antes salía el mes
             * completo aunque hubiera entrado el día 20 o hubiera
             * faltado cuatro días.
             */
            $suyas = $asistencias->get($empleado->id, collect());
            $dias = $contarDias($empleado, $desde, $hasta, $suyas, $fechasDeAsueto);

            $salarioDiario = round((float) $empleado->salario_base / ContarDiasDeSueldo::DIAS_DEL_MES, 2);
            $sueldo = round($salarioDiario * $dias['dias_pagados'], 2);
            $descontadoPorFaltas = round($salarioDiario * $dias['no_pagados'], 2);

            $recargos = $contarRecargos(
                $salarioDiario,
                $suyas,
                $asuetos,
                $horasExtra->get($empleado->id, collect()),
            );

            return [
                'empleado' => [
                    'id' => $empleado->id,
                    'nombre' => $empleado->nombre,
                    'puesto' => $empleado->puesto,
                ],
                'salario_base' => round((float) $empleado->salario_base, 2),
                'salario_diario' => $salarioDiario,
                // Cómo se repartió el mes: lo primero que se pregunta
                // cuando el sueldo no sale redondo.
                'dias' => $dias,
                'sueldo' => $sueldo,
                'descontado_por_faltas' => $descontadoPorFaltas,
                'faltas' => [
                    'total' => $suyas->where('estado', Asistencia::FALTA)->count(),
                    'justificadas' => $suyas
                        ->where('estado', Asistencia::FALTA)
                        ->where('justificada', true)
                        ->count(),
                ],
                'dias_marcados' => $suyas
                    ->filter(fn (Asistencia $a) => $a->estado !== Asistencia::PRESENTE)
                    ->map(fn (Asistencia $a) => [
                        'fecha' => $a->fecha->toDateString(),
                        'estado' => $a->estado,
                        'texto' => Asistencia::COMO_SE_DICE[$a->estado] ?? $a->estado,
                        'se_paga' => $a->se_paga,
                        'justificada' => $a->justificada,
                        'motivo' => $a->motivo,
                    ])
                    ->values(),
                'garrafones_entregados' => $garrafones,
                'casas_atendidas' => (int) ($paradasPorEmpleado[$empleado->id]?->atendidas ?? 0),
                'paradas' => (int) ($paradasPorEmpleado[$empleado->id]?->paradas ?? 0),
                'comision_por_garrafon' => round((float) $empleado->comision_por_garrafon, 2),
                'comision' => $comision,
                'asuetos' => $recargos['asuetos'],
                'horas_extra' => $recargos['horas_extra'],
                'recargos' => $recargos['monto'],
                'descuentos' => $porCobrar,
                // Lo que se le entrega en la mano.
                'a_pagar' => round($sueldo + $comision + $recargos['monto'] - $porCobrar, 2),
                'detalle_descuentos' => $suyos->map(fn (DescuentoEmpleado $d) => [
                    'id' => $d->id,
                    'fecha' => $d->fecha,
                    'tipo' => $d->tipo,
                    'concepto' => $d->concepto,
                    'monto' => $d->monto,
                    'estado' => $d->estado,
                    'nota' => $d->nota,
                    'ruta' => $d->jornada?->ruta?->nombre,
                ])->values(),
            ];
        });

        return response()->json([
            'periodo' => [
                'desde' => $desde->toDateString(),
                'hasta' => $hasta->toDateString(),
            ],
            'totales' => [
                'salarios' => round((float) $filas->sum('sueldo'), 2),
                'descontado_por_faltas' => round((float) $filas->sum('descontado_por_faltas'), 2),
                'comisiones' => round((float) $filas->sum('comision'), 2),
                'recargos' => round((float) $filas->sum('recargos'), 2),
                'asuetos_trabajados' => (int) $filas->sum(fn (array $fila) => $fila['asuetos']['dias']),
                'horas_extra' => round((float) $filas->sum(fn (array $fila) => $fila['horas_extra']['horas']), 2),
                'descuentos' => round((float) $filas->sum('descuentos'), 2),
                'a_pagar' => round((float) $filas->sum('a_pagar'), 2),
            ],
            'data' => $filas,
        ]);
    }

    /** Anotar un descuento a mano: un adelanto, un préstamo, un daño. */
    public function guardarDescuento(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'empleado_id' => [
                'required',
                Rule::exists('empleados', 'id')
                    ->where('empresa_id', $request->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
            'fecha' => ['nullable', 'date', 'before_or_equal:today'],
            'tipo' => ['nullable', Rule::in(['adelanto', 'prestamo', 'faltante_cuadre', 'otro'])],
            'concepto' => ['required', 'string', 'max:255'],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ]);

        $descuento = DescuentoEmpleado::create([
            ...$validado,
            'empresa_id' => $request->user()->empresa_id,
            'fecha' => $validado['fecha'] ?? today(),
            'tipo' => $validado['tipo'] ?? 'otro',
            'estado' => 'pendiente',
            'registrado_por' => $request->user()->id,
        ]);

        return response()->json(['data' => $descuento->fresh()], 201);
    }

    /**
     * Marcar un descuento como ya cobrado, o perdonarlo.
     *
     * No se borra: un descuento que desaparece es justo lo que el
     * empleado va a reclamar el día de pago.
     */
    public function cambiarDescuento(Request $request, DescuentoEmpleado $descuento): JsonResponse
    {
        $validado = $request->validate([
            'estado' => ['required', Rule::in(self::ESTADOS)],
            'nota' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($validado['estado'] === 'perdonado' && blank($validado['nota'] ?? $descuento->nota)) {
            throw new ReglaDeNegocio(
                'Para perdonar un descuento hay que escribir por qué.',
                'nota',
            );
        }

        $descuento->update([
            'estado' => $validado['estado'],
            'nota' => $validado['nota'] ?? $descuento->nota,
        ]);

        return response()->json(['data' => $descuento->fresh()]);
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function periodo(Request $request): array
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        return [
            Carbon::parse($validado['desde'] ?? today()->startOfMonth()->toDateString())->startOfDay(),
            Carbon::parse($validado['hasta'] ?? today()->toDateString())->startOfDay(),
        ];
    }
}
