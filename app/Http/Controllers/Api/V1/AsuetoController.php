<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Models\Asueto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * El calendario de asuetos de la purificadora.
 *
 * Quien descansa el asueto se le paga igual; quien viene a trabajarlo
 * se le paga el recargo que el día tenga puesto. Los del año se pueden
 * traer de un jalón para no escribirlos a mano uno por uno.
 */
class AsuetoController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'anio' => ['nullable', 'integer', 'between:2000,2100'],
        ]);

        $anio = (int) ($validado['anio'] ?? today()->year);

        $asuetos = Asueto::query()
            ->whereYear('fecha', $anio)
            ->orderBy('fecha')
            ->get();

        return response()->json([
            'anio' => $anio,
            'resumen' => [
                'cuantos' => $asuetos->where('activo', true)->count(),
                'ya_pasaron' => $asuetos
                    ->where('activo', true)
                    ->filter(fn (Asueto $a) => $a->fecha->lessThan(today()))
                    ->count(),
            ],
            'data' => $asuetos->map(fn (Asueto $a) => $this->comoSeVe($a))->values(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $validado = $this->validar($request);

        if (Asueto::where('fecha', $validado['fecha'])->exists()) {
            throw new ReglaDeNegocio(
                'El '.Carbon::parse($validado['fecha'])->format('d/m/Y').' ya está en el calendario.',
                'fecha',
            );
        }

        $asueto = Asueto::create([
            ...$validado,
            'empresa_id' => $request->user()->empresa_id,
        ]);

        return response()->json(['data' => $this->comoSeVe($asueto->refresh())], 201);
    }

    public function update(Request $request, Asueto $asueto): JsonResponse
    {
        $validado = $this->validar($request);

        if (Asueto::where('fecha', $validado['fecha'])->whereKeyNot($asueto->id)->exists()) {
            throw new ReglaDeNegocio(
                'El '.Carbon::parse($validado['fecha'])->format('d/m/Y').' ya está en el calendario.',
                'fecha',
            );
        }

        $asueto->update($validado);

        return response()->json(['data' => $this->comoSeVe($asueto->refresh())]);
    }

    /**
     * Quitar un asueto del calendario.
     *
     * Se borra de verdad: un asueto no es un movimiento de dinero, y lo
     * que ya se pagó quedó anotado en la asistencia de quien lo
     * trabajó, no aquí.
     */
    public function destroy(Asueto $asueto): JsonResponse
    {
        $asueto->delete();

        return response()->json(null, 204);
    }

    /**
     * Traer los asuetos de ley de Guatemala de un año.
     *
     * Los que ya estén puestos no se tocan: si alguien le cambió el
     * recargo al 15 de septiembre, ese cambio se queda.
     */
    public function deGuatemala(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'anio' => ['required', 'integer', 'between:2000,2100'],
        ]);

        $anio = (int) $validado['anio'];
        $empresaId = $request->user()->empresa_id;

        $yaEstan = Asueto::query()
            ->whereYear('fecha', $anio)
            ->pluck('fecha')
            ->map(fn ($fecha) => Carbon::parse($fecha)->toDateString())
            ->all();

        $nuevos = collect(Asueto::deGuatemala($anio))
            ->reject(fn (array $dia) => in_array($dia['fecha'], $yaEstan, true))
            ->values();

        DB::transaction(function () use ($nuevos, $empresaId) {
            foreach ($nuevos as $dia) {
                Asueto::create([
                    'empresa_id' => $empresaId,
                    'fecha' => $dia['fecha'],
                    'nombre' => $dia['nombre'],
                ]);
            }
        });

        return response()->json([
            'anio' => $anio,
            'agregados' => $nuevos->count(),
            'ya_estaban' => count($yaEstan),
            'data' => Asueto::whereYear('fecha', $anio)
                ->orderBy('fecha')
                ->get()
                ->map(fn (Asueto $a) => $this->comoSeVe($a))
                ->values(),
        ], 201);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request): array
    {
        $validado = $request->validate([
            'fecha' => ['required', 'date'],
            'nombre' => ['required', 'string', 'max:120'],
            // Uno es pagar el día corriente; dos es lo de ley.
            'recargo' => ['nullable', 'numeric', 'between:1,5'],
            'activo' => ['nullable', 'boolean'],
        ], [
            'recargo.between' => 'El recargo va de 1 (día corriente) a 5 veces el día.',
        ]);

        // Lo que no vino no se toca: deja los valores de siempre.
        return array_filter($validado, fn ($valor) => $valor !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function comoSeVe(Asueto $asueto): array
    {
        return [
            'id' => $asueto->id,
            'fecha' => $asueto->fecha->toDateString(),
            'nombre' => $asueto->nombre,
            'recargo' => round((float) $asueto->recargo, 2),
            'activo' => $asueto->activo,
            'dia_de_la_semana' => $this->diaEnPalabras($asueto->fecha),
        ];
    }

    private function diaEnPalabras(Carbon $fecha): string
    {
        return [
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'Sábado',
            7 => 'Domingo',
        ][$fecha->dayOfWeekIso];
    }
}
