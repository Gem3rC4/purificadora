<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarProductoRequest;
use App\Http\Resources\V1\ProductoResource;
use App\Models\Cliente;
use App\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

class ProductoController extends Controller
{
    /**
     * Catálogo de productos. Con ?cliente_id= devuelve ya resuelto el precio
     * que le toca a ese cliente, que es lo que la app del repartidor
     * descarga antes de salir a la ruta.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'tipo' => ['nullable', 'string', 'max:20'],
            'solo_vendibles' => ['nullable', 'boolean'],
            'incluir_inactivos' => ['nullable', 'boolean'],
            'cliente_id' => ['nullable', 'integer'],
        ]);

        $cliente = isset($validado['cliente_id'])
            ? Cliente::find($validado['cliente_id'])
            : null;

        $productos = Producto::query()
            ->when(
                filled($validado['buscar'] ?? null),
                fn ($query) => $query->where(function ($q) use ($validado) {
                    $termino = '%'.$validado['buscar'].'%';
                    $q->whereRaw('unaccent(nombre) ilike unaccent(?)', [$termino])
                        ->orWhere('codigo', 'ilike', $termino);
                }),
            )
            ->when($validado['tipo'] ?? null, fn ($q, $tipo) => $q->where('tipo', $tipo))
            ->when($validado['solo_vendibles'] ?? false, fn ($q) => $q->vendibles())
            ->when(! ($validado['incluir_inactivos'] ?? false), fn ($q) => $q->where('activo', true))
            ->orderBy('tipo')
            ->orderBy('nombre')
            ->get();

        if ($cliente) {
            $productos->each(function (Producto $producto) use ($cliente) {
                $producto->precio_para_cliente = $producto->precioPara($cliente);
            });
        }

        return ProductoResource::collection($productos);
    }

    public function store(GuardarProductoRequest $request): JsonResponse
    {
        $producto = Producto::create($request->validated())->refresh();

        return (new ProductoResource($producto))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Producto $producto): ProductoResource
    {
        return new ProductoResource($producto);
    }

    public function update(GuardarProductoRequest $request, Producto $producto): ProductoResource
    {
        $producto->update($request->validated());

        return new ProductoResource($producto);
    }

    /**
     * Un producto con movimientos no se borra: rompería el histórico de
     * ventas y el kardex. Se desactiva.
     */
    public function destroy(Producto $producto): JsonResponse
    {
        if ($producto->movimientosInventario()->exists()) {
            return response()->json([
                'message' => 'No se puede eliminar un producto con movimientos registrados. Desactívelo en su lugar.',
            ], Response::HTTP_CONFLICT);
        }

        $producto->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }
}
