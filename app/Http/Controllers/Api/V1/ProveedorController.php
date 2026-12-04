<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ProveedorResource;
use App\Models\Proveedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProveedorController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'incluir_inactivos' => ['nullable', 'boolean'],
            'con_saldo' => ['nullable', 'boolean'],
        ]);

        $proveedores = Proveedor::query()
            ->when(
                filled($validado['buscar'] ?? null),
                fn ($q) => $q->whereRaw('unaccent(nombre) ilike unaccent(?)', ['%'.$validado['buscar'].'%']),
            )
            ->when(! ($validado['incluir_inactivos'] ?? false), fn ($q) => $q->where('activo', true))
            // Lo que se le debe viaja con cada uno: es la cifra por la
            // que se abre esta pantalla.
            ->withSum(
                ['gastos as saldo' => fn ($q) => $q->where('al_credito', true)->whereNull('fecha_pago')],
                'monto',
            )
            ->orderBy('nombre')
            ->get()
            ->when(
                $validado['con_saldo'] ?? false,
                fn ($lista) => $lista->filter(fn ($p) => (float) $p->saldo > 0)->values(),
            );

        return ProveedorResource::collection($proveedores);
    }

    public function store(Request $request): JsonResponse
    {
        // Sin refresh() el alta contesta «activo: null» y la pantalla
        // enseña al proveedor recién creado como dado de baja.
        $proveedor = Proveedor::create([
            ...$this->validar($request),
            'empresa_id' => $request->user()->empresa_id,
        ])->refresh();

        return (new ProveedorResource($proveedor))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Proveedor $proveedor): ProveedorResource
    {
        $proveedor->saldo = $proveedor->saldo();

        return new ProveedorResource($proveedor);
    }

    public function update(Request $request, Proveedor $proveedor): ProveedorResource
    {
        $proveedor->update($this->validar($request, $proveedor));

        return new ProveedorResource($proveedor);
    }

    /** No se borra a quien ya tiene compras anotadas: se da de baja. */
    public function destroy(Proveedor $proveedor): JsonResponse
    {
        $proveedor->update(['activo' => false]);

        return response()->json(['data' => new ProveedorResource($proveedor)]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validar(Request $request, ?Proveedor $proveedor = null): array
    {
        return $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:255',
                Rule::unique('proveedores', 'nombre')
                    ->where('empresa_id', $request->user()->empresa_id)
                    ->whereNull('deleted_at')
                    ->ignore($proveedor?->id),
            ],
            'nit' => ['nullable', 'string', 'max:20'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'contacto' => ['nullable', 'string', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'dias_credito' => ['nullable', 'integer', 'min:0', 'max:365'],
            'notas' => ['nullable', 'string', 'max:500'],
            'activo' => ['boolean'],
        ], [
            'nombre.unique' => 'Ya hay un proveedor con ese nombre.',
        ]);
    }
}
