<?php

namespace App\Http\Requests\V1;

use App\Models\Venta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegistrarVentaRequest extends FormRequest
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
            // Lo genera el celular para que un reintento de sincronización
            // no registre la venta dos veces.
            'uuid' => ['nullable', 'uuid'],

            'canal' => ['required', Rule::in([Venta::CANAL_PLANTA, Venta::CANAL_RUTA])],
            'forma_pago' => ['required', Rule::in([
                Venta::PAGO_CONTADO,
                Venta::PAGO_CREDITO,
                Venta::PAGO_MIXTO,
            ])],
            'monto_contado' => ['required_if:forma_pago,mixto', 'numeric', 'min:0'],
            'descuento' => ['nullable', 'numeric', 'min:0'],

            'cliente_id' => [
                'nullable',
                Rule::exists('clientes', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'jornada_ruta_id' => [
                // Una venta de mostrador puede mandarlo explícitamente en
                // nulo, pero no con un valor: quien decide si se descuenta
                // el inventario de planta es la jornada, así que canal y
                // jornada tienen que decir lo mismo o el agua saldría de la
                // nada.
                'nullable',
                'required_if:canal,ruta',
                'prohibited_unless:canal,ruta',
                Rule::exists('jornadas_ruta', 'id')->where('empresa_id', $empresaId),
            ],
            'pedido_id' => [
                'nullable',
                Rule::exists('pedidos', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],

            'fecha_hora' => ['nullable', 'date'],
            'creada_en_dispositivo_at' => ['nullable', 'date'],

            'envases_entregados' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'envases_recibidos' => ['nullable', 'integer', 'min:0', 'max:9999'],

            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => [
                'required',
                Rule::exists('productos', 'id')
                    ->where('empresa_id', $empresaId)
                    ->whereNull('deleted_at'),
            ],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:9999'],
            // Lo que de verdad se le cobró al cliente. Si difiere del precio
            // de lista, la diferencia queda registrada como descuento.
            'items.*.precio_cobrado' => ['nullable', 'numeric', 'min:0'],

            'notas' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'La venta necesita al menos un producto.',
            'jornada_ruta_id.required_if' => 'Una venta en ruta necesita la jornada del camión.',
            'jornada_ruta_id.prohibited_unless' => 'Una venta de mostrador no lleva ruta.',
            'monto_contado.required_if' => 'En un pago mixto hay que indicar cuánto se pagó de contado.',
        ];
    }
}
