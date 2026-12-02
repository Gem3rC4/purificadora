<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarVehiculoRequest;
use App\Http\Resources\V1\VehiculoResource;
use App\Models\Vehiculo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class VehiculoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'incluir_inactivos' => ['nullable', 'boolean'],
        ]);

        $vehiculos = Vehiculo::query()
            ->when(! ($validado['incluir_inactivos'] ?? false), fn ($q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get();

        return VehiculoResource::collection($vehiculos);
    }

    public function store(GuardarVehiculoRequest $request): JsonResponse
    {
        $vehiculo = Vehiculo::create($request->validated())->refresh();

        return (new VehiculoResource($vehiculo))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Vehiculo $vehiculo): VehiculoResource
    {
        return new VehiculoResource($vehiculo);
    }

    public function update(GuardarVehiculoRequest $request, Vehiculo $vehiculo): VehiculoResource
    {
        $vehiculo->update($request->validated());

        return new VehiculoResource($vehiculo);
    }

    public function destroy(Vehiculo $vehiculo): JsonResponse
    {
        $vehiculo->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
