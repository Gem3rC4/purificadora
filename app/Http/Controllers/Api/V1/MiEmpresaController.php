<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarMiEmpresaRequest;
use App\Http\Resources\V1\EmpresaResource;
use App\Models\Empresa;
use Illuminate\Http\Request;

/**
 * Los datos de la purificadora: lo que sale en el menú y, más
 * adelante, en los documentos que se le entregan al cliente.
 */
class MiEmpresaController extends Controller
{
    public function show(Request $request): EmpresaResource
    {
        return new EmpresaResource($this->suEmpresa($request));
    }

    public function update(GuardarMiEmpresaRequest $request): EmpresaResource
    {
        $empresa = $this->suEmpresa($request);
        $datos = $request->validated();

        // El depósito del envase no es columna de la tabla: es un ajuste
        // libre, porque hay purificadoras que no cobran garantía.
        $deposito = $datos['deposito_por_garrafon'] ?? null;
        unset($datos['deposito_por_garrafon']);

        $empresa->update($datos);

        if ($request->has('deposito_por_garrafon')) {
            $empresa->guardarConfig(
                'deposito_por_garrafon',
                (float) $deposito > 0 ? number_format((float) $deposito, 2, '.', '') : null,
            );
        }

        return new EmpresaResource($empresa->fresh());
    }

    private function suEmpresa(Request $request): Empresa
    {
        $empresa = $request->user()->empresa;

        if (! $empresa) {
            throw new ReglaDeNegocio('Su cuenta no pertenece a ninguna purificadora.');
        }

        return $empresa;
    }
}
