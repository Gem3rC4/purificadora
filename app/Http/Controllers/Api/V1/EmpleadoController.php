<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarEmpleadoRequest;
use App\Http\Resources\V1\EmpleadoResource;
use App\Models\Empleado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class EmpleadoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'puesto' => ['nullable', 'string', 'max:30'],
            'incluir_inactivos' => ['nullable', 'boolean'],
        ]);

        $empleados = Empleado::query()
            ->with('descuentos')
            ->when($validado['puesto'] ?? null, fn ($q, $puesto) => $q->where('puesto', $puesto))
            ->when(! ($validado['incluir_inactivos'] ?? false), fn ($q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get();

        return EmpleadoResource::collection($empleados);
    }

    public function store(GuardarEmpleadoRequest $request): JsonResponse
    {
        $empleado = Empleado::create($request->validated())->refresh();

        return (new EmpleadoResource($empleado))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Empleado $empleado): EmpleadoResource
    {
        return new EmpleadoResource($empleado->load('descuentos'));
    }

    public function update(GuardarEmpleadoRequest $request, Empleado $empleado): EmpleadoResource
    {
        $empleado->update($request->validated());

        return new EmpleadoResource($empleado);
    }

    /**
     * Quien ya salió a ruta tiene historial que sostiene los cuadres: se
     * da de baja, no se borra.
     */
    public function destroy(Empleado $empleado): JsonResponse
    {
        if ($empleado->jornadas()->exists()) {
            throw new ReglaDeNegocio(
                'Este empleado ya tiene rutas registradas. Dele de baja en vez de eliminarlo.',
            );
        }

        $empleado->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
