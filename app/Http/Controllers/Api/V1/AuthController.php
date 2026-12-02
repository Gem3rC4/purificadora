<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\LoginRequest;
use App\Http\Resources\V1\UsuarioResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Entrega un token de Sanctum. El repartidor usa el mismo endpoint desde
     * el celular; el token se guarda y viaja en cada sincronización.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        /** @var User|null $usuario */
        $usuario = User::withoutGlobalScopes()
            ->where('email', $request->string('email'))
            ->first();

        if (! $usuario || ! Hash::check($request->string('password'), $usuario->password)) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales no coinciden con nuestros registros.'],
            ]);
        }

        if (! $usuario->activo) {
            throw ValidationException::withMessages([
                'email' => ['Este usuario está desactivado. Consulte con el administrador.'],
            ]);
        }

        if ($usuario->empresa && ! $usuario->empresa->activo) {
            throw ValidationException::withMessages([
                'email' => ['La purificadora está desactivada. Consulte con el administrador.'],
            ]);
        }

        $usuario->forceFill(['ultimo_acceso_at' => now()])->save();

        $token = $usuario->createToken(
            $request->string('dispositivo')->value() ?: 'api',
        )->plainTextToken;

        return response()->json([
            'token' => $token,
            'usuario' => new UsuarioResource($usuario->load('empresa', 'empleado')),
        ]);
    }

    /** Datos del usuario autenticado, para que el frontend arme su menú. */
    public function perfil(Request $request): UsuarioResource
    {
        return new UsuarioResource($request->user()->load('empresa', 'empleado'));
    }

    /** Cierra la sesión actual sin tocar los tokens de otros dispositivos. */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['mensaje' => 'Sesión cerrada.']);
    }
}
