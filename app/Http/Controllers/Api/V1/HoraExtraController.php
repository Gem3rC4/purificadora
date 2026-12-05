<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Models\Empleado;
use App\Models\HoraExtra;
use App\Services\Planilla\ContarDiasDeSueldo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Las horas que alguien se quedó de más.
 *
 * Se anotan el día que pasan, no el día de pago: a fin de mes nadie se
 * acuerda de que el martes la ruta regresó a las siete.
 */
class HoraExtraController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'empleado_id' => ['nullable', 'integer'],
        ]);

        $desde = Carbon::parse($validado['desde'] ?? today()->startOfMonth()->toDateString())->startOfDay();
        $hasta = Carbon::parse($validado['hasta'] ?? today()->toDateString())->startOfDay();

        $horas = HoraExtra::query()
            ->with('empleado:id,nombre,puesto,salario_base')
            ->when($validado['empleado_id'] ?? null, fn ($q, $id) => $q->where('empleado_id', $id))
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'periodo' => ['desde' => $desde->toDateString(), 'hasta' => $hasta->toDateString()],
            'resumen' => [
                'horas' => round((float) $horas->sum('horas'), 2),
                'monto' => round((float) $horas->sum(fn (HoraExtra $h) => $this->cuantoVale($h)), 2),
            ],
            'data' => $horas->map(fn (HoraExtra $h) => $this->comoSeVe($h))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'empleado_id' => [
                'required',
                Rule::exists('empleados', 'id')
                    ->where('empresa_id', $request->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
            'fecha' => ['required', 'date', 'before_or_equal:today'],
            'horas' => ['required', 'numeric', 'min:0.25', 'max:12'],
            // Uno y medio es lo de ley; se deja a mano por si se arregla distinto.
            'recargo' => ['nullable', 'numeric', 'between:1,3'],
            'motivo' => ['nullable', 'string', 'max:255'],
        ], [
            'fecha.before_or_equal' => 'No se pueden anotar horas extra de un día que no ha pasado.',
            'horas.min' => 'Lo menos que se puede anotar es un cuarto de hora.',
            'horas.max' => 'Doce horas extra en un día no cuadran: revise el dato.',
            'recargo.between' => 'El recargo va de 1 (hora corriente) a 3 veces la hora.',
        ]);

        $empleado = Empleado::findOrFail($validado['empleado_id']);
        $fecha = Carbon::parse($validado['fecha'])->startOfDay();

        if ($empleado->fecha_ingreso && $fecha->lessThan($empleado->fecha_ingreso)) {
            throw new ReglaDeNegocio(sprintf(
                '«%s» entró el %s: no se le pueden anotar horas de antes.',
                $empleado->nombre,
                $empleado->fecha_ingreso->format('d/m/Y'),
            ), 'fecha');
        }

        /*
         * Lo de un mismo día se suma en lugar de guardarse dos veces: si
         * alguien anota tres horas y luego otra, fueron cuatro, no dos
         * renglones que el día de pago nadie va a saber si se repitieron.
         */
        $yaHay = HoraExtra::query()
            ->where('empleado_id', $empleado->id)
            ->whereDate('fecha', $fecha)
            ->sum('horas');

        if ((float) $yaHay + (float) $validado['horas'] > 12.0001) {
            throw new ReglaDeNegocio(sprintf(
                'El %s ya tiene %s horas extra anotadas: entre todas no pueden pasar de 12.',
                $fecha->format('d/m/Y'),
                rtrim(rtrim(number_format((float) $yaHay, 2), '0'), '.'),
            ), 'horas');
        }

        $hora = HoraExtra::create([
            'empresa_id' => $empleado->empresa_id,
            'empleado_id' => $empleado->id,
            'fecha' => $fecha->toDateString(),
            'horas' => $validado['horas'],
            ...array_filter(
                ['recargo' => $validado['recargo'] ?? null, 'motivo' => $validado['motivo'] ?? null],
                fn ($valor) => $valor !== null,
            ),
            'registrado_por' => $request->user()->id,
        ]);

        return response()->json(['data' => $this->comoSeVe($hora->refresh()->load('empleado'))], 201);
    }

    /** Se anotó por error. */
    public function destroy(HoraExtra $horaExtra): JsonResponse
    {
        $horaExtra->delete();

        return response()->json(null, 204);
    }

    /** Lo que esas horas valen con el sueldo que el empleado tiene hoy. */
    private function cuantoVale(HoraExtra $hora): float
    {
        $salarioDiario = (float) ($hora->empleado?->salario_base ?? 0) / ContarDiasDeSueldo::DIAS_DEL_MES;
        $valorHora = $salarioDiario / HoraExtra::HORAS_DE_JORNADA;

        return round($valorHora * (float) $hora->horas * (float) $hora->recargo, 2);
    }

    /**
     * @return array<string, mixed>
     */
    private function comoSeVe(HoraExtra $hora): array
    {
        return [
            'id' => $hora->id,
            'empleado' => [
                'id' => $hora->empleado_id,
                'nombre' => $hora->empleado?->nombre,
                'puesto' => $hora->empleado?->puesto,
            ],
            'fecha' => $hora->fecha->toDateString(),
            'horas' => round((float) $hora->horas, 2),
            'recargo' => round((float) $hora->recargo, 2),
            'motivo' => $hora->motivo,
            'monto' => $this->cuantoVale($hora),
        ];
    }
}
