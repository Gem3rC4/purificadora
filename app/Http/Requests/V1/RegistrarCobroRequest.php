<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarCobroRequest extends FormRequest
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
            'uuid' => ['nullable', 'uuid'],
            'cliente_id' => [
                'required',
                Rule::exists('clientes', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            // Cobrar más de lo que el cliente debe tiene que ser
            // deliberado, no un error de dedo.
            'es_anticipo' => ['boolean'],
            'forma_pago' => ['nullable', Rule::in(['efectivo', 'transferencia', 'deposito', 'cheque'])],
            // Un depósito o transferencia sin número de boleta no se puede
            // rastrear después con el banco.
            'referencia' => [
                'nullable', 'string', 'max:60',
                Rule::requiredIf(fn () => in_array(
                    $this->input('forma_pago'),
                    ['transferencia', 'deposito', 'cheque'],
                    true,
                )),
            ],
            'jornada_ruta_id' => [
                'nullable',
                Rule::exists('jornadas_ruta', 'id')->where('empresa_id', $empresaId),
            ],
            'fecha_hora' => ['nullable', 'date'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'monto.min' => 'El abono tiene que ser mayor que cero.',
            'referencia.required' => 'Anote el número de boleta o referencia del pago.',
        ];
    }
}
