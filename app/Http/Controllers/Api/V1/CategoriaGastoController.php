<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarCategoriaGastoRequest;
use App\Http\Resources\V1\CategoriaGastoResource;
use App\Models\CategoriaGasto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class CategoriaGastoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'solo_de_ruta' => ['nullable', 'boolean'],
            'incluir_inactivas' => ['nullable', 'boolean'],
        ]);

        $categorias = CategoriaGasto::query()
            ->when($validado['solo_de_ruta'] ?? false, fn ($q) => $q->where('es_de_ruta', true))
            ->when(! ($validado['incluir_inactivas'] ?? false), fn ($q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get();

        return CategoriaGastoResource::collection($categorias);
    }

    public function store(GuardarCategoriaGastoRequest $request): JsonResponse
    {
        $categoria = CategoriaGasto::create($request->validated())->refresh();

        return (new CategoriaGastoResource($categoria))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function update(GuardarCategoriaGastoRequest $request, CategoriaGasto $categoria): CategoriaGastoResource
    {
        $categoria->update($request->validated());

        return new CategoriaGastoResource($categoria);
    }

    public function destroy(CategoriaGasto $categoria): JsonResponse
    {
        if ($categoria->gastos()->exists()) {
            throw new ReglaDeNegocio(
                'Esta categoría ya tiene gastos registrados. Desactívela en vez de eliminarla.',
            );
        }

        $categoria->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
