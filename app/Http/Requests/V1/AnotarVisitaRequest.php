<?php

namespace App\Http\Requests\V1;

use App\Models\VisitaRuta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnotarVisitaRequest extends FormRequest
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
            // Lo pone el celular para que un reintento no duplique.
            'uuid' => ['nullable', 'uuid'],
            'jornada_ruta_id' => [
                'required',
                Rule::exists('jornadas_ruta', 'id')->where('empresa_id', $this->user()->empresa_id),
            ],
            'cliente_id' => [
                'required',
                Rule::exists('clientes', 'id')
                    ->where('empresa_id', $this->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
            'resultado' => ['required', Rule::in(VisitaRuta::RESULTADOS)],
            // «Otro» sin explicación no le dice nada a nadie en la planta.
            'nota' => [
                Rule::requiredIf(fn () => $this->input('resultado') === VisitaRuta::RESULTADO_OTRO),
                'nullable',
                'string',
                'max:255',
            ],
            'hora' => ['nullable', 'date'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nota.required' => 'Escriba qué pasó en esa casa.',
        ];
    }
}
