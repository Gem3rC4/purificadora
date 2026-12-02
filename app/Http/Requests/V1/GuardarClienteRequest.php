<?php

namespace App\Http\Requests\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarClienteRequest extends FormRequest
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
        $clienteId = $this->route('cliente')?->id;

        return [
            'codigo' => [
                'nullable', 'string', 'max:40',
                Rule::unique('clientes', 'codigo')
                    ->where('empresa_id', $empresaId)
                    ->ignore($clienteId)
                    ->whereNull('deleted_at'),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::in(['casa', 'tienda', 'empresa', 'institucion'])],
            'nit' => ['nullable', 'string', 'max:20'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'telefono_alterno' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'referencia' => ['nullable', 'string', 'max:255'],
            'municipio' => ['nullable', 'string', 'max:255'],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
            'ruta_id' => [
                'nullable',
                Rule::exists('rutas', 'id')->where('empresa_id', $empresaId),
            ],
            'orden_en_ruta' => ['nullable', 'integer', 'min:1', 'max:999'],
            'permite_credito' => ['boolean'],
            // Activar el crédito sin escribir un límite dejaba al cliente
            // con crédito ilimitado, que es lo contrario de lo que el dueño
            // cree que está haciendo.
            'limite_credito' => [
                // «nullable» va primero para que, al no mandar nada, el
                // error sea «falta el límite» y no «no es un número».
                'nullable',
                Rule::requiredIf(fn () => $this->boolean('permite_credito')),
                'numeric',
                Rule::when($this->boolean('permite_credito'), ['min:0.01'], ['min:0']),
            ],
            'dias_credito' => ['integer', 'min:0', 'max:365'],
            'limite_garrafones_prestados' => ['nullable', 'integer', 'min:0'],
            'notas' => ['nullable', 'string'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'ruta_id' => 'ruta',
            'permite_credito' => 'crédito',
            'limite_credito' => 'límite de crédito',
            'dias_credito' => 'días de crédito',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.unique' => 'Ya existe otro cliente con ese código.',
            'ruta_id.exists' => 'La ruta seleccionada no existe en esta purificadora.',
            'limite_credito.required' => 'Si le autoriza crédito, indique hasta cuánto puede deberle.',
            'limite_credito.min' => 'El límite de crédito tiene que ser mayor que cero.',
        ];
    }
}
