<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AbrirJornadaRequest extends FormRequest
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
        $empresaId = $this->user()->empresa_id;

        $empleadoDeLaEmpresa = Rule::exists('empleados', 'id')
            ->where('empresa_id', $empresaId)
            ->where('activo', true)
            ->whereNull('deleted_at');

        return [
            'ruta_id' => [
                'required',
                Rule::exists('rutas', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'repartidor_id' => ['required', $empleadoDeLaEmpresa],
            // Nadie se ayuda a sí mismo: si va solo, va solo.
            'ayudante_id' => ['nullable', 'different:repartidor_id', $empleadoDeLaEmpresa],
            'vehiculo_id' => [
                'nullable',
                Rule::exists('vehiculos', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'fecha' => ['nullable', 'date'],
            'hora_salida' => ['nullable', 'date'],

            'carga' => ['required', 'array', 'min:1'],
            'carga.*.producto_id' => [
                'required',
                Rule::exists('productos', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'carga.*.cantidad' => ['required', 'integer', 'min:1', 'max:99999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'carga.required' => 'Indique qué lleva el camión.',
            'repartidor_id.required' => 'Indique quién sale con la ruta.',
            'ayudante_id.different' => 'El ayudante tiene que ser otra persona. Si va solo, deje «Va solo».',
        ];
    }
}
