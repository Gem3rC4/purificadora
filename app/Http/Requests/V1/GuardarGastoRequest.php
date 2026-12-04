<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarGastoRequest extends FormRequest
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
            'fecha' => ['nullable', 'date', 'before_or_equal:today'],
            'descripcion' => ['required', 'string', 'max:255'],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:9999999'],
            'categoria_gasto_id' => [
                'required',
                Rule::exists('categorias_gasto', 'id')->where('empresa_id', $empresaId),
            ],
            'jornada_ruta_id' => [
                'nullable',
                Rule::exists('jornadas_ruta', 'id')->where('empresa_id', $empresaId),
            ],
            'empleado_id' => [
                'nullable',
                Rule::exists('empleados', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'vehiculo_id' => [
                'nullable',
                Rule::exists('vehiculos', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'con_comprobante' => ['boolean'],
            // Sin número, el comprobante no se puede buscar después.
            'numero_comprobante' => [
                'nullable', 'string', 'max:60',
                Rule::requiredIf(fn () => $this->boolean('con_comprobante')),
            ],
            'proveedor' => ['nullable', 'string', 'max:255'],
            'forma_pago' => ['nullable', Rule::in(['efectivo', 'transferencia', 'credito'])],
            // Si salió de la gaveta del mostrador, entra en el corte de caja.
            'pagado_de_caja' => ['boolean'],
            'nota' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fecha.before_or_equal' => 'No se pueden registrar gastos con fecha futura.',
            'numero_comprobante.required' => 'Anote el número de la factura o recibo.',
            'categoria_gasto_id.required' => 'Indique de qué es el gasto.',
        ];
    }
}
