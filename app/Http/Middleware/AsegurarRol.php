<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restringe una ruta a ciertos roles: `rol:admin,operador`.
 * El superadministrador pasa siempre.
 */
class AsegurarRol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $usuario = $request->user();

        if ($usuario->rol === User::ROL_SUPERADMIN || in_array($usuario->rol, $roles, true)) {
            return $next($request);
        }

        return response()->json([
            'message' => 'No tiene permiso para realizar esta acción.',
        ], Response::HTTP_FORBIDDEN);
    }
}
