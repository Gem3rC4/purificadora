<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarRutaRequest;
use App\Http\Resources\V1\RutaResource;
use App\Models\Ruta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class RutaController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'incluir_inactivas' => ['nullable', 'boolean'],
        ]);

        $rutas = Ruta::query()
            ->with('repartidor')
            ->withCount('clientes')
            ->when(! ($validado['incluir_inactivas'] ?? false), fn ($q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get();

        return RutaResource::collection($rutas);
    }

    public function store(GuardarRutaRequest $request): JsonResponse
    {
        $ruta = Ruta::create($request->validated())->refresh();

        return (new RutaResource($ruta->load('repartidor')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Ruta $ruta): RutaResource
    {
        return new RutaResource($ruta->load('repartidor')->loadCount('clientes'));
    }

    public function update(GuardarRutaRequest $request, Ruta $ruta): RutaResource
    {
        $ruta->update($request->validated());

        return new RutaResource($ruta->load('repartidor'));
    }

    public function destroy(Ruta $ruta): JsonResponse
    {
        if ($ruta->jornadas()->exists()) {
            throw new ReglaDeNegocio(
                'Esta ruta ya tiene historial de salidas. Desactívela en vez de eliminarla.',
            );
        }

        $ruta->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
