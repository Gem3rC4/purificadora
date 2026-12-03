<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarUsuarioRequest;
use App\Http\Resources\V1\UsuarioResource;
use App\Models\Empleado;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

/**
 * Las cuentas con las que la gente entra al sistema.
 *
 * Es lo primero que se necesita al instalar en una purificadora: darle
 * su cuenta al dueño, a quien atiende el mostrador y a cada repartidor.
 */
class UsuarioController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'incluir_inactivos' => ['nullable', 'boolean'],
        ]);

        $usuarios = $this->deMiEmpresa($request)
            ->with('empleado')
            ->when(! ($validado['incluir_inactivos'] ?? false), fn ($q) => $q->where('activo', true))
            ->orderBy('name')
            ->get();

        return UsuarioResource::collection($usuarios);
    }

    public function store(GuardarUsuarioRequest $request): JsonResponse
    {
        $datos = $request->validated();

        $usuario = DB::transaction(function () use ($datos, $request) {
            $usuario = User::create([
                'empresa_id' => $request->user()->empresa_id,
                'name' => $datos['name'],
                'email' => $datos['email'],
                'password' => $datos['password'],
                'rol' => $datos['rol'],
                'telefono' => $datos['telefono'] ?? null,
                'activo' => $datos['activo'] ?? true,
            ]);

            $this->ligarAlEmpleado($usuario, $datos['empleado_id'] ?? null);

            return $usuario->refresh();
        });

        return (new UsuarioResource($usuario->load('empleado')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Request $request, User $usuario): UsuarioResource
    {
        $this->exigirQueSeaDeMiEmpresa($request, $usuario);

        return new UsuarioResource($usuario->load('empleado'));
    }

    public function update(GuardarUsuarioRequest $request, User $usuario): UsuarioResource
    {
        $datos = $request->validated();

        $this->exigirQueSeaDeMiEmpresa($request, $usuario);
        $this->exigirQueQuedeUnAdministrador($request, $usuario, $datos);

        DB::transaction(function () use ($datos, $usuario) {
            $usuario->update([
                'name' => $datos['name'],
                'email' => $datos['email'],
                'rol' => $datos['rol'],
                'telefono' => $datos['telefono'] ?? null,
                'activo' => $datos['activo'] ?? $usuario->activo,
                // La contraseña solo cambia si escribieron una nueva.
                ...(filled($datos['password'] ?? null) ? ['password' => $datos['password']] : []),
            ]);

            $this->ligarAlEmpleado($usuario, $datos['empleado_id'] ?? null);
        });

        return new UsuarioResource($usuario->fresh()->load('empleado'));
    }

    /**
     * Las cuentas no se borran: se desactivan. El historial de ventas y
     * cierres apunta a quién las registró.
     */
    public function destroy(Request $request, User $usuario): JsonResponse
    {
        $this->exigirQueSeaDeMiEmpresa($request, $usuario);

        if ($usuario->id === $request->user()->id) {
            throw new ReglaDeNegocio('No puede desactivar su propia cuenta.');
        }

        $this->exigirQueQuedeUnAdministrador($request, $usuario, ['activo' => false, 'rol' => $usuario->rol]);

        $usuario->update(['activo' => false]);
        $usuario->tokens()->delete();

        return response()->json(['mensaje' => 'La cuenta quedó desactivada.']);
    }

    /**
     * Cambiarle la contraseña a alguien que la olvidó, que es como se
     * resuelve en una purificadora: no hay correo de recuperación.
     */
    public function cambiarContrasena(Request $request, User $usuario): JsonResponse
    {
        $this->exigirQueSeaDeMiEmpresa($request, $usuario);

        $validado = $request->validate([
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        $usuario->update(['password' => $validado['password']]);

        // Se cierran sus sesiones: si la cambió por sospecha, de nada
        // serviría dejar el token viejo funcionando.
        $usuario->tokens()->delete();

        return response()->json(['mensaje' => 'Contraseña cambiada. Tendrá que volver a entrar.']);
    }

    /**
     * Sin un administrador activo nadie podría volver a entrar a
     * configurar la purificadora.
     *
     * @param  array<string, mixed>  $datos
     */
    private function exigirQueQuedeUnAdministrador(Request $request, User $usuario, array $datos): void
    {
        $dejaDeSerAdmin = $usuario->rol === User::ROL_ADMIN
            && (($datos['rol'] ?? $usuario->rol) !== User::ROL_ADMIN || ($datos['activo'] ?? true) === false);

        if (! $dejaDeSerAdmin) {
            return;
        }

        $otros = $this->deMiEmpresa($request)
            ->where('rol', User::ROL_ADMIN)
            ->where('activo', true)
            ->whereKeyNot($usuario->id)
            ->count();

        if ($otros === 0) {
            throw new ReglaDeNegocio(
                'Es el único administrador activo. Nombre a otro antes de quitarle el puesto.',
                'rol',
            );
        }
    }

    /**
     * Las cuentas se consultan por empresa a mano: User no lleva el filtro
     * automático, porque el login tiene que buscarlas antes de saber de qué
     * purificadora es quien entra.
     *
     * @return Builder<User>
     */
    private function deMiEmpresa(Request $request)
    {
        return User::query()->where('empresa_id', $request->user()->empresa_id);
    }

    /**
     * Sin esto el dueño de una purificadora podría ver —y cambiarle la
     * contraseña a— la gente de otra, porque la ruta acepta cualquier id.
     */
    private function exigirQueSeaDeMiEmpresa(Request $request, User $usuario): void
    {
        if ($usuario->empresa_id !== $request->user()->empresa_id) {
            abort(Response::HTTP_NOT_FOUND);
        }
    }

    /** Un empleado tiene una sola cuenta, y una cuenta un solo empleado. */
    private function ligarAlEmpleado(User $usuario, ?int $empleadoId): void
    {
        Empleado::where('user_id', $usuario->id)->update(['user_id' => null]);

        if ($empleadoId) {
            Empleado::whereKey($empleadoId)->update(['user_id' => $usuario->id]);
        }
    }
}
