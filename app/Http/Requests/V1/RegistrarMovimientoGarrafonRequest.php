<?php

namespace App\Http\Requests\V1;

use App\Models\MovimientoGarrafon;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarMovimientoGarrafonRequest extends FormRequest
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
        $esAjuste = $this->input('tipo') === MovimientoGarrafon::TIPO_AJUSTE;

        return [
            'cliente_id' => [
                'required',
                Rule::exists('clientes', 'id')
                    ->where('empresa_id', $this->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
            'tipo' => ['required', Rule::in([
                MovimientoGarrafon::TIPO_DEVOLUCION,
                MovimientoGarrafon::TIPO_PRESTAMO,
                MovimientoGarrafon::TIPO_PERDIDA,
                MovimientoGarrafon::TIPO_AJUSTE,
            ])],
            // El ajuste admite números negativos: corrige para los dos lados.
            'cantidad' => $esAjuste
                ? ['required', 'integer', 'between:-9999,9999', 'not_in:0']
                : ['required', 'integer', 'min:1', 'max:9999'],
            // Un ajuste sin explicación no se puede auditar después.
            'concepto' => [$esAjuste ? 'required' : 'nullable', 'string', 'max:255'],
            'cobrar_al_cliente' => ['boolean'],
            // El dinero del envase: lo que el cliente deja en garantía.
            'cobrar_deposito' => ['boolean'],
            'devolver_deposito' => ['boolean'],
            'usar_deposito' => ['boolean'],
            'monto_deposito' => ['nullable', 'numeric', 'min:0.01', 'max:9999999'],
            'jornada_ruta_id' => [
                'nullable',
                Rule::exists('jornadas_ruta', 'id')->where('empresa_id', $this->user()->empresa_id),
            ],
            'precio_envase' => [
                'nullable',
                'numeric',
                'min:0.01',
                Rule::requiredIf(fn () => $this->boolean('cobrar_al_cliente')),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'concepto.required' => 'Un ajuste necesita explicación: escriba por qué se corrige.',
            'cantidad.not_in' => 'El ajuste tiene que mover algo.',
            'precio_envase.required' => 'Indique a cuánto se le cobra cada garrafón perdido.',
        ];
    }
}
