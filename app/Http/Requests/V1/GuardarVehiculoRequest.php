<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;

class GuardarVehiculoRequest extends FormRequest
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
            'placa' => ['nullable', 'string', 'max:20'],
            'capacidad_garrafones' => ['nullable', 'integer', 'min:1', 'max:9999'],
            'activo' => ['boolean'],
        ];
    }
}
