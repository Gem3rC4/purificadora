<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarEmpleadoRequest extends FormRequest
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
        return [
            'nombre' => ['required', 'string', 'max:255'],
            'puesto' => ['required', Rule::in([
                'repartidor', 'ayudante', 'operador_planta', 'vendedor', 'administrador',
            ])],
            'dpi' => ['nullable', 'string', 'max:20'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'fecha_ingreso' => ['nullable', 'date'],
            'fecha_baja' => ['nullable', 'date', 'after_or_equal:fecha_ingreso'],
            'salario_base' => ['numeric', 'min:0'],
            'comision_por_garrafon' => ['numeric', 'min:0'],
            'user_id' => [
                'nullable',
                Rule::exists('users', 'id')
                    ->where('empresa_id', $this->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
            'activo' => ['boolean'],
        ];
    }
}
