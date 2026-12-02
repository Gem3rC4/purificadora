<?php

namespace App\Http\Middleware;

use App\Models\Empresa;
use App\Models\Scopes\EmpresaScope;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comprueba que el usuario autenticado siga activo y pertenezca a una
 * purificadora activa. Es la segunda barrera del aislamiento multiempresa:
 * el filtro de consultas lo pone EmpresaScope, este corta la petición antes.
 */
class AsegurarEmpresaActiva
{
    /** Cabecera con la que el superadministrador elige purificadora. */
    public const CABECERA_EMPRESA = 'X-Empresa';

    public function handle(Request $request, Closure $next): Response
    {
        // En un worker de larga vida el valor anterior podría sobrevivir a
        // la petición; se limpia siempre al entrar.
        EmpresaScope::usarEmpresa(null);

        $usuario = $request->user();

        if (! $usuario->activo) {
            return response()->json([
                'message' => 'Este usuario está desactivado.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($usuario->esSuperadmin()) {
            return $this->atenderAlSuperadmin($request, $next);
        }

        if (! $usuario->empresa || ! $usuario->empresa->activo) {
            return response()->json([
                'message' => 'La purificadora no está activa.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }

    /**
     * El superadministrador no pertenece a ninguna purificadora, así que
     * indica en cuál trabaja con la cabecera X-Empresa. Sin ella no ve
     * datos de nadie, que es justo lo que debe pasar.
     */
    private function atenderAlSuperadmin(Request $request, Closure $next): Response
    {
        $empresaId = $request->header(self::CABECERA_EMPRESA);

        if (blank($empresaId)) {
            return $next($request);
        }

        $empresa = Empresa::find((int) $empresaId);

        if (! $empresa) {
            return response()->json([
                'message' => 'Esa purificadora no existe.',
            ], Response::HTTP_NOT_FOUND);
        }

        if (! $empresa->activo) {
            return response()->json([
                'message' => 'Esa purificadora no está activa.',
            ], Response::HTTP_FORBIDDEN);
        }

        EmpresaScope::usarEmpresa($empresa->id);

        return $next($request);
    }
}
