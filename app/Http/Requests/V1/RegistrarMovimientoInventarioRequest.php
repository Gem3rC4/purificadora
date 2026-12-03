<?php

namespace App\Http\Requests\V1;

use App\Models\MovimientoInventario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarMovimientoInventarioRequest extends FormRequest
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
        $esAjuste = $this->input('tipo') === MovimientoInventario::TIPO_AJUSTE;

        return [
            'producto_id' => [
                'required',
                Rule::exists('productos', 'id')
                    ->where('empresa_id', $this->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
            'tipo' => ['required', Rule::in([
                MovimientoInventario::TIPO_PRODUCCION,
                MovimientoInventario::TIPO_COMPRA,
                MovimientoInventario::TIPO_MERMA,
                MovimientoInventario::TIPO_AJUSTE,
            ])],
            'cantidad' => $esAjuste
                ? ['required', 'numeric', 'between:-99999,99999', 'not_in:0']
                : ['required', 'numeric', 'min:0.01', 'max:99999'],
            // Lo que no responde a un hecho tiene que explicarse.
            'concepto' => [$esAjuste ? 'required' : 'nullable', 'string', 'max:255'],
            'costo_unitario' => ['nullable', 'numeric', 'min:0'],
            'fecha_hora' => ['nullable', 'date', 'before_or_equal:now'],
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
            'fecha_hora.before_or_equal' => 'No se puede registrar producción con fecha futura.',
        ];
    }
}
