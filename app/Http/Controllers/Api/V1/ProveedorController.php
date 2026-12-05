<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\GastoResource;
use App\Http\Resources\V1\ProveedorResource;
use App\Models\Gasto;
use App\Models\Proveedor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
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
            /*
             * Lo que se le debe viaja con cada uno: es la cifra por la
             * que se abre esta pantalla. Es el monto de cada compra al
             * crédito menos lo que ya se le haya abonado, no el monto
             * pelado: una cuenta a medio pagar no se debe entera.
             */
            ->select('proveedores.*')
            ->selectRaw(<<<'SQL'
                (
                    select coalesce(sum(
                        gastos.monto - coalesce(
                            (select sum(abonos_gasto.monto) from abonos_gasto where abonos_gasto.gasto_id = gastos.id),
                            0
                        )
                    ), 0)
                    from gastos
                    where gastos.proveedor_id = proveedores.id
                      and gastos.al_credito = true
                      and gastos.fecha_pago is null
                      and gastos.deleted_at is null
                ) as saldo
            SQL)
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

    /**
     * El proveedor con todo lo que se le ha comprado.
     *
     * No basta con saber cuánto se le debe: al renegociar sirve ver
     * cuánto se le compra al año y si fue subiendo los precios.
     */
    public function show(Request $request, Proveedor $proveedor): JsonResponse
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
        ]);

        $desde = Carbon::parse($validado['desde'] ?? today()->subYear()->toDateString());
        $hasta = Carbon::parse($validado['hasta'] ?? today()->toDateString());

        $compras = $proveedor->gastos()
            ->with(['categoria', 'abonos'])
            ->whereDate('fecha', '>=', $desde)
            ->whereDate('fecha', '<=', $hasta)
            ->orderByDesc('fecha')
            ->orderByDesc('id')
            ->get();

        $proveedor->saldo = $proveedor->saldo();

        return response()->json([
            'data' => (new ProveedorResource($proveedor))->resolve($request),
            'periodo' => [
                'desde' => $desde->toDateString(),
                'hasta' => $hasta->toDateString(),
            ],
            'resumen' => [
                'compras' => $compras->count(),
                'total' => round((float) $compras->sum('monto'), 2),
                'al_credito' => round((float) $compras->where('al_credito', true)->sum('monto'), 2),
                'por_pagar' => round($compras->sum(fn (Gasto $gasto) => $gasto->saldo()), 2),
                'ultima_compra' => $compras->first()?->fecha?->toDateString(),
            ],
            // En qué se le compra: dice si es el del diésel o el de los
            // tapones, y cuánto pesa cada cosa.
            'por_categoria' => $compras
                ->groupBy(fn (Gasto $gasto) => $gasto->categoria?->nombre ?? 'Sin categoría')
                ->map(fn ($suyos, $categoria) => [
                    'categoria' => $categoria,
                    'compras' => $suyos->count(),
                    'total' => round((float) $suyos->sum('monto'), 2),
                ])
                ->sortByDesc('total')
                ->values(),
            'compras' => GastoResource::collection($compras)->resolve($request),
        ]);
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
