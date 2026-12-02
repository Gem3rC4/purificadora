<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarPedidoRequest extends FormRequest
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
            // Lo genera el celular para que un reintento al recuperar
            // señal no cree el pedido dos veces.
            'uuid' => ['nullable', 'uuid'],
            'cliente_id' => [
                'required',
                Rule::exists('clientes', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'fecha_entrega' => ['nullable', 'date', 'after_or_equal:today'],
            'origen' => ['nullable', Rule::in(['whatsapp', 'llamada', 'mostrador', 'ruta', 'portal'])],
            'forma_pago_prevista' => ['nullable', Rule::in(['contado', 'credito'])],
            'ruta_id' => [
                'nullable',
                Rule::exists('rutas', 'id')->where('empresa_id', $empresaId),
            ],
            'direccion_entrega' => ['nullable', 'string', 'max:255'],
            'notas' => ['nullable', 'string'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => [
                'required',
                Rule::exists('productos', 'id')
                    ->where('empresa_id', $empresaId)
                    ->where('vendible', true)
                    ->whereNull('deleted_at'),
            ],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:9999'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'El pedido necesita al menos un producto.',
            'items.*.producto_id.exists' => 'Uno de los productos no está disponible para la venta.',
            'fecha_entrega.after_or_equal' => 'La fecha de entrega no puede ser anterior a hoy.',
        ];
    }
}
