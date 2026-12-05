<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Models\Empleado;
use App\Models\HorarioEmpleado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Qué días y a qué horas trabaja cada quien.
 *
 * Es lo que decide si un día sin venir es una falta o es su descanso.
 */
class HorarioEmpleadoController extends Controller
{
    public function show(Empleado $empleado): JsonResponse
    {
        return response()->json(['data' => $this->comoSeVe($empleado)]);
    }

    public function guardar(Request $request, Empleado $empleado): JsonResponse
    {
        $validado = $request->validate([
            'dias' => ['required', 'array', 'size:7'],
            'dias.*.dia' => ['required', 'integer', 'between:1,7'],
            'dias.*.trabaja' => ['required', 'boolean'],
            'dias.*.hora_entrada' => ['nullable', 'date_format:H:i'],
            'dias.*.hora_salida' => ['nullable', 'date_format:H:i'],
        ]);

        $dias = collect($validado['dias'])->keyBy('dia');

        if ($dias->count() !== 7) {
            throw new ReglaDeNegocio('El horario tiene que traer los siete días de la semana.', 'dias');
        }

        if ($dias->every(fn ($dia) => ! $dia['trabaja'])) {
            throw new ReglaDeNegocio('Alguna vez tiene que trabajar: marque al menos un día.', 'dias');
        }

        foreach ($dias as $dia) {
            if ($dia['trabaja'] && $dia['hora_entrada'] && $dia['hora_salida']
                && $dia['hora_salida'] <= $dia['hora_entrada']) {
                throw new ReglaDeNegocio(
                    'El '.strtolower(HorarioEmpleado::DIAS[$dia['dia']]).' sale antes de entrar.',
                    'dias',
                );
            }
        }

        DB::transaction(function () use ($dias, $empleado) {
            foreach ($dias as $dia) {
                HorarioEmpleado::updateOrCreate(
                    ['empleado_id' => $empleado->id, 'dia' => $dia['dia']],
                    [
                        'empresa_id' => $empleado->empresa_id,
                        'trabaja' => $dia['trabaja'],
                        // El día que descansa no lleva horas.
                        'hora_entrada' => $dia['trabaja'] ? ($dia['hora_entrada'] ?? null) : null,
                        'hora_salida' => $dia['trabaja'] ? ($dia['hora_salida'] ?? null) : null,
                    ],
                );
            }
        });

        return response()->json(['data' => $this->comoSeVe($empleado->fresh())]);
    }

    /**
     * @return array<string, mixed>
     */
    private function comoSeVe(Empleado $empleado): array
    {
        $puestos = $empleado->horario()->get()->keyBy('dia');

        return [
            'empleado_id' => $empleado->id,
            'dias' => collect(HorarioEmpleado::DIAS)->map(function (string $nombre, int $dia) use ($puestos) {
                $suyo = $puestos->get($dia);

                return [
                    'dia' => $dia,
                    'nombre' => $nombre,
                    // Sin horario puesto se asume de lunes a sábado.
                    'trabaja' => $suyo ? $suyo->trabaja : $dia !== 7,
                    'hora_entrada' => $suyo?->hora_entrada ? substr((string) $suyo->hora_entrada, 0, 5) : null,
                    'hora_salida' => $suyo?->hora_salida ? substr((string) $suyo->hora_salida, 0, 5) : null,
                    'en_palabras' => $suyo ? $suyo->enPalabras() : ($dia === 7 ? 'Descansa' : 'Trabaja'),
                ];
            })->values(),
        ];
    }
}
