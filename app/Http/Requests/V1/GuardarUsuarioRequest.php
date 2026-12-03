<?php

namespace App\Http\Requests\V1;

use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class GuardarUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $usuarioId = $this->route('usuario')?->id;

        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required', 'email', 'max:255',
                // El correo identifica a la persona en todo el sistema, no
                // solo dentro de su purificadora.
                Rule::unique('users', 'email')->ignore($usuarioId)->whereNull('deleted_at'),
            ],
            // Al crear hace falta; al editar, solo si se la quieren cambiar.
            'password' => [
                $usuarioId ? 'nullable' : 'required',
                'confirmed',
                Password::min(8),
            ],
            'rol' => ['required', Rule::in([
                User::ROL_ADMIN,
                User::ROL_OPERADOR,
                User::ROL_REPARTIDOR,
            ])],
            'telefono' => ['nullable', 'string', 'max:30'],
            'activo' => ['boolean'],
            // A quién corresponde en la planilla. El repartidor lo necesita
            // para que el sistema sepa cuál es su ruta.
            'empleado_id' => [
                'nullable',
                Rule::exists('empleados', 'id')
                    ->where('empresa_id', $this->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'Ya hay una cuenta con ese correo.',
            'password.required' => 'Escriba una contraseña para la cuenta nueva.',
            'password.confirmed' => 'Las dos contraseñas no coinciden.',
            'rol.required' => 'Indique qué puede hacer esta persona en el sistema.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'el nombre',
            'rol' => 'el rol',
            'empleado_id' => 'el empleado',
        ];
    }
}
