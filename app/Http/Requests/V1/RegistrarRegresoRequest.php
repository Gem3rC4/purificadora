<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarRegresoRequest extends FormRequest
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

        return [
            'hora_regreso' => ['nullable', 'date'],

            // Lo que el camión trae de vuelta, por producto.
            'regreso' => ['present', 'array'],
            'regreso.*.producto_id' => [
                'required',
                Rule::exists('productos', 'id')->where('empresa_id', $empresaId),
            ],
            'regreso.*.cantidad' => ['required', 'integer', 'min:0', 'max:99999'],

            // Conteo de billetes y monedas.
            'conteo' => ['present', 'array'],
            'conteo.*.denominacion' => ['required', 'numeric', 'min:0.01', 'max:1000'],
            'conteo.*.cantidad' => ['required', 'integer', 'min:0', 'max:99999'],
        ];
    }
}
