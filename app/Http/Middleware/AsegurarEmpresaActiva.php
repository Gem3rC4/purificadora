<?php

namespace App\Http\Middleware;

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
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (! $usuario->activo) {
            return response()->json([
                'message' => 'Este usuario está desactivado.',
            ], Response::HTTP_FORBIDDEN);
        }

        if ($usuario->esSuperadmin()) {
            return $next($request);
        }

        if (! $usuario->empresa || ! $usuario->empresa->activo) {
            return response()->json([
                'message' => 'La purificadora no está activa.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
