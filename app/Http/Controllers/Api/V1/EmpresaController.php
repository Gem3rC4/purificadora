<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Empresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Las purificadoras dadas de alta. Solo las ve el superadministrador, que
 * es quien vende e instala el sistema.
 */
class EmpresaController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'incluir_inactivas' => ['nullable', 'boolean'],
        ]);

        $empresas = Empresa::query()
            ->when(! ($validado['incluir_inactivas'] ?? false), fn ($q) => $q->where('activo', true))
            ->orderBy('nombre')
            ->get()
            ->map(fn (Empresa $empresa) => [
                'id' => $empresa->id,
                'nombre' => $empresa->nombre,
                'nombre_comercial' => $empresa->nombre_comercial,
                'municipio' => $empresa->municipio,
                'departamento' => $empresa->departamento,
                'activo' => $empresa->activo,
            ]);

        return response()->json(['data' => $empresas]);
    }
}
