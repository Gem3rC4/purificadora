<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\LoginRequest;
use App\Http\Resources\V1\UsuarioResource;
use App\Models\Scopes\EmpresaScope;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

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
            'usuario' => new UsuarioResource($this->conSuEmpleado($usuario)),
        ]);
    }

    /** Datos del usuario autenticado, para que el frontend arme su menú. */
    public function perfil(Request $request): UsuarioResource
    {
        return new UsuarioResource($this->conSuEmpleado($request->user()));
    }

    /**
     * Carga la purificadora y el empleado del usuario.
     *
     * El empleado hay que traerlo diciendo de qué purificadora es. En el
     * login todavía no hay nadie autenticado, así que el filtro de
     * empresa —que por seguridad cierra cuando no sabe en cuál está—
     * dejaba la relación vacía: el repartidor entraba y el sistema le
     * decía que no era ningún empleado.
     */
    private function conSuEmpleado(User $usuario): User
    {
        $usuario->load('empresa');

        if ($usuario->empresa_id === null) {
            return $usuario;
        }

        return EmpresaScope::paraEmpresa(
            $usuario->empresa_id,
            fn () => $usuario->load('empleado'),
        );
    }

    /**
     * Cambiar uno mismo su contraseña.
     *
     * Hasta ahora solo el dueño podía cambiar contraseñas, y de las de
     * otros: un repartidor que sospechara que alguien le vio la suya
     * tenía que ir a pedírselo. Se exige la actual para que un celular
     * prestado y desbloqueado no sirva para quedarse con la cuenta.
     */
    public function cambiarMiContrasena(Request $request): JsonResponse
    {
        $validado = $request->validate([
            'actual' => ['required', 'string'],
            'password' => ['required', 'confirmed', Password::min(8), 'different:actual'],
        ]);

        $usuario = $request->user();

        if (! Hash::check($validado['actual'], $usuario->password)) {
            throw ValidationException::withMessages([
                'actual' => ['Esa no es su contraseña actual.'],
            ]);
        }

        $usuario->update(['password' => $validado['password']]);

        /*
         * Se cierran las demás sesiones y se deja viva la de aquí: si la
         * cambió porque alguien se la vio, de nada serviría dejarle el
         * token abierto en el otro teléfono.
         *
         * Puede no haber token con el que comparar —una sesión de
         * prueba, o una por cookie—, y entonces se cierran todas.
         */
        $enUso = $usuario->currentAccessToken();
        $idEnUso = $enUso instanceof PersonalAccessToken ? $enUso->getKey() : null;

        $usuario->tokens()
            ->when($idEnUso, fn ($consulta) => $consulta->whereKeyNot($idEnUso))
            ->delete();

        return response()->json([
            'mensaje' => 'Contraseña cambiada. Las sesiones de otros aparatos quedaron cerradas.',
        ]);
    }

    /** Cierra la sesión actual sin tocar los tokens de otros dispositivos. */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['mensaje' => 'Sesión cerrada.']);
    }
}
