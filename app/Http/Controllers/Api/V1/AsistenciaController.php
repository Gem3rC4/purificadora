<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Models\Asistencia;
use App\Models\Asueto;
use App\Models\Empleado;
use App\Services\Planilla\ContarDiasDeSueldo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Quién vino a trabajar y quién no.
 *
 * Se anota solo lo que se sale de lo normal: si de alguien no hay nada
 * escrito en un día, es que vino. Obligar a marcar presente a cinco
 * personas todos los días sería la manera más segura de que nadie
 * marque nada.
 */
class AsistenciaController extends Controller
{
    public function index(Request $request, ContarDiasDeSueldo $contar): JsonResponse
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'empleado_id' => ['nullable', 'integer'],
        ]);

        $desde = Carbon::parse($validado['desde'] ?? today()->startOfMonth()->toDateString())->startOfDay();
        $hasta = Carbon::parse($validado['hasta'] ?? today()->toDateString())->startOfDay();

        $empleados = Empleado::query()
            ->with('horario')
            ->when($validado['empleado_id'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->where('activo', true)
            ->orderBy('nombre')
            ->get();

        /*
         * El calendario de asuetos del periodo. Sirve para dos cosas:
         * pintarlos en la cuadrícula —para que nadie marque falta un
         * día que la purificadora estaba cerrada— y para no contarlos
         * como días que le tocaba venir.
         */
        $asuetos = Asueto::query()
            ->where('activo', true)
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->orderBy('fecha')
            ->get();

        $fechasDeAsueto = $asuetos->map(fn (Asueto $a) => $a->fecha->toDateString())->all();

        $porEmpleado = Asistencia::query()
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->orderBy('fecha')
            ->get()
            ->groupBy('empleado_id');

        $filas = $empleados->map(function (Empleado $empleado) use (
            $porEmpleado,
            $contar,
            $desde,
            $hasta,
            $fechasDeAsueto,
        ) {
            $suyas = $porEmpleado->get($empleado->id, collect());
            $dias = $contar($empleado, $desde, $hasta, $suyas, $fechasDeAsueto);

            return [
                'empleado' => [
                    'id' => $empleado->id,
                    'nombre' => $empleado->nombre,
                    'puesto' => $empleado->puesto,
                ],
                'dias_que_trabaja' => $empleado->diasQueTrabaja(),
                'dias' => $dias,
                'faltas' => $suyas->where('estado', Asistencia::FALTA)->count(),
                'faltas_justificadas' => $suyas
                    ->where('estado', Asistencia::FALTA)
                    ->where('justificada', true)
                    ->count(),
                'asuetos_trabajados' => $suyas->where('estado', Asistencia::ASUETO_TRABAJADO)->count(),
                'marcas' => $suyas->map(fn (Asistencia $a) => $this->comoSeVe($a))->values(),
            ];
        });

        return response()->json([
            'periodo' => ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()],
            'asuetos' => $asuetos->map(fn (Asueto $a) => [
                'id' => $a->id,
                'fecha' => $a->fecha->toDateString(),
                'nombre' => $a->nombre,
                'recargo' => round((float) $a->recargo, 2),
            ])->values(),
            'estados' => collect(Asistencia::ESTADOS)->map(fn (string $estado) => [
                'estado' => $estado,
                'texto' => Asistencia::COMO_SE_DICE[$estado],
                'se_paga' => Asistencia::SE_PAGA_POR_OMISION[$estado],
            ]),
            'data' => $filas,
        ]);
    }

    /**
     * Anotar un día, o varios seguidos.
     *
     * Lo de «varios seguidos» no es un lujo: las vacaciones y las
     * incapacidades vienen en bloque, y marcarlas una por una es como
     * se termina de no marcarlas.
     */
    public function store(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'empleado_id' => [
                'required',
                Rule::exists('empleados', 'id')
                    ->where('empresa_id', $request->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
            'desde' => ['required', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'estado' => ['required', Rule::in(Asistencia::ESTADOS)],
            'se_paga' => ['nullable', 'boolean'],
            'justificada' => ['nullable', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:255'],
            'hora_entrada' => ['nullable', 'date_format:H:i'],
            'hora_salida' => ['nullable', 'date_format:H:i', 'after:hora_entrada'],
        ], [
            'hora_salida.after' => 'La hora de salida tiene que ser después de la de entrada.',
        ]);

        $empleado = Empleado::findOrFail($validado['empleado_id']);

        $desde = Carbon::parse($validado['desde'])->startOfDay();
        $hasta = Carbon::parse($validado['hasta'] ?? $validado['desde'])->startOfDay();

        if ($desde->diffInDays($hasta) > 60) {
            throw new ReglaDeNegocio('No se pueden marcar más de 60 días de un solo.', 'hasta');
        }

        if ($empleado->fecha_ingreso && $desde->lessThan($empleado->fecha_ingreso)) {
            throw new ReglaDeNegocio(sprintf(
                '«%s» entró el %s: no se le puede marcar nada de antes.',
                $empleado->nombre,
                $empleado->fecha_ingreso->format('d/m/Y'),
            ), 'desde');
        }

        $justificada = (bool) ($validado['justificada'] ?? false);

        if ($validado['estado'] === Asistencia::FALTA && $justificada && blank($validado['motivo'] ?? null)) {
            throw new ReglaDeNegocio(
                'Para dar por justificada una falta hay que escribir el motivo.',
                'motivo',
            );
        }

        $sePaga = array_key_exists('se_paga', $validado) && $validado['se_paga'] !== null
            ? (bool) $validado['se_paga']
            : Asistencia::SE_PAGA_POR_OMISION[$validado['estado']];

        $esAsueto = $validado['estado'] === Asistencia::ASUETO_TRABAJADO;

        /*
         * «Trabajó el asueto» solo se puede decir de un día que esté en
         * el calendario: si no, el recargo saldría de la nada y nadie
         * podría explicar después de dónde vino.
         */
        $fechasDeAsueto = $esAsueto
            ? Asueto::query()
                ->where('activo', true)
                ->whereDate('fecha', '>=', $desde)
                ->whereDate('fecha', '<=', $hasta)
                ->pluck('fecha')
                ->map(fn ($fecha) => Carbon::parse($fecha)->toDateString())
                ->all()
            : [];

        if ($esAsueto && $fechasDeAsueto === []) {
            throw new ReglaDeNegocio(
                $desde->equalTo($hasta)
                    ? 'El '.$desde->format('d/m/Y').' no es asueto: agréguelo primero al calendario.'
                    : 'En esas fechas no hay ningún asueto en el calendario.',
                'desde',
            );
        }

        $marcadas = [];

        for ($dia = $desde->copy(); $dia->lessThanOrEqualTo($hasta); $dia->addDay()) {
            /*
             * El asueto se marca aunque caiga en su día de descanso: si
             * vino, vino, y eso se le paga.
             */
            if ($esAsueto) {
                if (! in_array($dia->toDateString(), $fechasDeAsueto, true)) {
                    continue;
                }
            } elseif (! $empleado->leTocaTrabajar($dia)) {
                // El día que descansa no se marca: no faltó, le tocaba.
                continue;
            }

            $marcadas[] = Asistencia::updateOrCreate(
                ['empleado_id' => $empleado->id, 'fecha' => $dia->toDateString()],
                [
                    'empresa_id' => $empleado->empresa_id,
                    'estado' => $validado['estado'],
                    'se_paga' => $sePaga,
                    'justificada' => $justificada,
                    'motivo' => $validado['motivo'] ?? null,
                    'hora_entrada' => $validado['hora_entrada'] ?? null,
                    'hora_salida' => $validado['hora_salida'] ?? null,
                    'registrado_por' => $request->user()->id,
                ],
            );
        }

        if ($marcadas === []) {
            throw new ReglaDeNegocio(
                'Esos días «'.$empleado->nombre.'» descansa: no hay nada que marcar.',
                'desde',
            );
        }

        return response()->json([
            'data' => collect($marcadas)->map(fn (Asistencia $a) => $this->comoSeVe($a))->values(),
        ], 201);
    }

    /** Se marcó por error: el día vuelve a ser un día normal de trabajo. */
    public function destroy(Asistencia $asistencia): JsonResponse
    {
        $asistencia->delete();

        return response()->json(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function comoSeVe(Asistencia $asistencia): array
    {
        return [
            'id' => $asistencia->id,
            'empleado_id' => $asistencia->empleado_id,
            'fecha' => $asistencia->fecha->toDateString(),
            'estado' => $asistencia->estado,
            'texto' => Asistencia::COMO_SE_DICE[$asistencia->estado] ?? $asistencia->estado,
            'se_paga' => $asistencia->se_paga,
            'justificada' => $asistencia->justificada,
            'motivo' => $asistencia->motivo,
            'hora_entrada' => $asistencia->hora_entrada ? substr((string) $asistencia->hora_entrada, 0, 5) : null,
            'hora_salida' => $asistencia->hora_salida ? substr((string) $asistencia->hora_salida, 0, 5) : null,
        ];
    }
}
