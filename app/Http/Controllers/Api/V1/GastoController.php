<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarGastoRequest;
use App\Http\Resources\V1\GastoResource;
use App\Models\Gasto;
use App\Models\JornadaRuta;
use App\Models\User;
use App\Services\Rutas\RecalcularJornada;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gastos de planta y de ruta.
 *
 * Los de ruta son especiales: si el repartidor trae comprobante, ese
 * dinero se le descuenta de lo que debe entregar. Sin comprobante, el
 * gasto se registra igual pero él sigue debiendo el efectivo.
 */
class GastoController extends Controller
{
    public function __construct(private readonly RecalcularJornada $recalcularJornada) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'categoria_gasto_id' => ['nullable', 'integer'],
            'jornada_ruta_id' => ['nullable', 'integer'],
            'solo_de_ruta' => ['nullable', 'boolean'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $gastos = Gasto::query()
            ->with(['categoria', 'empleado', 'vehiculo'])
            ->when($validado['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha', '>=', $d))
            ->when($validado['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha', '<=', $h))
            ->when($validado['categoria_gasto_id'] ?? null, fn ($q, $id) => $q->where('categoria_gasto_id', $id))
            ->when($validado['jornada_ruta_id'] ?? null, fn ($q, $id) => $q->where('jornada_ruta_id', $id))
            ->when($validado['solo_de_ruta'] ?? false, fn ($q) => $q->whereNotNull('jornada_ruta_id'))
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return GastoResource::collection($gastos);
    }

    public function store(GuardarGastoRequest $request): JsonResponse
    {
        $datos = $request->validated();

        if (! empty($datos['uuid']) && $existente = Gasto::where('uuid', $datos['uuid'])->first()) {
            return (new GastoResource($existente->load('categoria')))
                ->response()
                ->setStatusCode(Response::HTTP_OK);
        }

        try {
            $gasto = $this->crear($datos, $request);
        } catch (UniqueConstraintViolationException $e) {
            // Dos reintentos del celular llegaron a la vez.
            $yaGuardado = ! empty($datos['uuid'])
                ? Gasto::where('uuid', $datos['uuid'])->first()
                : null;

            if (! $yaGuardado) {
                throw $e;
            }

            return (new GastoResource($yaGuardado->load('categoria', 'empleado', 'vehiculo')))
                ->response()
                ->setStatusCode(Response::HTTP_OK);
        }

        return (new GastoResource($gasto->load('categoria', 'empleado', 'vehiculo')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function crear(array $datos, Request $request): Gasto
    {
        return DB::transaction(function () use ($datos, $request) {
            $jornada = $this->jornadaAbierta($datos['jornada_ruta_id'] ?? null, $request->user());

            $gasto = Gasto::create([
                ...$datos,
                'fecha' => $datos['fecha'] ?? today(),
                'registrado_por' => $request->user()->id,
            ]);

            if ($jornada) {
                ($this->recalcularJornada)($jornada);
            }

            return $gasto->refresh();
        });
    }

    public function show(Gasto $gasto): GastoResource
    {
        return new GastoResource($gasto->load('categoria', 'empleado', 'vehiculo'));
    }

    public function update(GuardarGastoRequest $request, Gasto $gasto): GastoResource
    {
        $this->exigirRutaAbierta($gasto);

        DB::transaction(function () use ($request, $gasto) {
            $datos = $request->validated();
            $this->jornadaAbierta($datos['jornada_ruta_id'] ?? null, $request->user());

            // Se guarda antes del update: después, Eloquent ya sincronizó
            // los originales y la ruta anterior se perdería sin recalcular,
            // quedándose con el gasto descontado.
            $jornadaAnterior = $gasto->jornada_ruta_id;

            $gasto->update($datos);

            foreach (array_unique(array_filter([$jornadaAnterior, $gasto->jornada_ruta_id])) as $jornadaId) {
                if ($jornada = JornadaRuta::find($jornadaId)) {
                    ($this->recalcularJornada)($jornada);
                }
            }
        });

        return new GastoResource($gasto->fresh()->load('categoria', 'empleado', 'vehiculo'));
    }

    public function destroy(Gasto $gasto): JsonResponse
    {
        $this->exigirRutaAbierta($gasto);

        DB::transaction(function () use ($gasto) {
            $jornada = $gasto->jornada_ruta_id ? JornadaRuta::find($gasto->jornada_ruta_id) : null;

            $gasto->delete();

            if ($jornada) {
                ($this->recalcularJornada)($jornada);
            }
        });

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    private function jornadaAbierta(?int $jornadaId, User $usuario): ?JornadaRuta
    {
        if (! $jornadaId) {
            return null;
        }

        $jornada = JornadaRuta::findOrFail($jornadaId);

        $jornada->exigirQuePuedaOperarla($usuario);

        if (in_array($jornada->estado, [JornadaRuta::ESTADO_CERRADA, JornadaRuta::ESTADO_ANULADA], true)) {
            throw new ReglaDeNegocio(
                'Esa ruta ya está cerrada. Pida al administrador que la reabra para registrar el gasto.',
                'jornada_ruta_id',
            );
        }

        return $jornada;
    }

    /** Tocar un gasto de una ruta cerrada movería un cuadre ya firmado. */
    private function exigirRutaAbierta(Gasto $gasto): void
    {
        if (! $gasto->jornada_ruta_id) {
            return;
        }

        $jornada = JornadaRuta::find($gasto->jornada_ruta_id);

        if ($jornada?->estaCerrada()) {
            throw new ReglaDeNegocio(
                'Este gasto pertenece a una ruta cerrada. Reábrala para poder corregirlo.',
            );
        }
    }
}
