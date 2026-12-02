<?php

namespace App\Http\Requests\V1;

use App\Models\JornadaRuta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CerrarJornadaRequest extends FormRequest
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
            'resolucion_faltante' => ['nullable', Rule::in([
                JornadaRuta::RESOLUCION_DESCUENTO,
                JornadaRuta::RESOLUCION_PERDIDA,
            ])],
            'nota_cierre' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
