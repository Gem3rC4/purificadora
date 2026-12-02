<?php

namespace App\Http\Requests\V1;

use App\Models\Producto;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GuardarProductoRequest extends FormRequest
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
        $productoId = $this->route('producto')?->id;

        return [
            'codigo' => [
                'nullable', 'string', 'max:40',
                Rule::unique('productos', 'codigo')
                    ->where('empresa_id', $empresaId)
                    ->ignore($productoId)
                    ->whereNull('deleted_at'),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'tipo' => ['required', Rule::in([
                Producto::TIPO_GARRAFON,
                Producto::TIPO_BOTELLA,
                Producto::TIPO_BOLSA,
                Producto::TIPO_INSUMO,
                'otro',
            ])],
            'unidad' => ['nullable', 'string', 'max:20'],
            'precio_base' => ['required', 'numeric', 'min:0'],
            'costo' => ['numeric', 'min:0'],
            'retornable' => ['boolean'],
            'vendible' => ['boolean'],
            'controla_existencia' => ['boolean'],
            'existencia_minima' => ['numeric', 'min:0'],
            'activo' => ['boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'precio_base' => 'precio',
            'existencia_minima' => 'existencia mínima',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.unique' => 'Ya existe otro producto con ese código.',
        ];
    }
}
