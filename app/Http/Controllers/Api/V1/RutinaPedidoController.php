<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\RutinaPedidoResource;
use App\Models\Cliente;
use App\Models\RutinaPedido;
use App\Services\Pedidos\GenerarPedidosDeRutina;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Las rutinas: «a esta casa, tanto, estos días».
 *
 * Se guardan desde la ficha del cliente, que es donde uno las sabe, y
 * el sistema arma los pedidos cada mañana.
 */
class RutinaPedidoController extends Controller
{
    /** Todas las rutinas, para ver de un vistazo quién tiene qué. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'dia' => ['nullable', 'integer', 'between:1,7'],
            'incluir_inactivas' => ['nullable', 'boolean'],
        ]);

        $rutinas = RutinaPedido::query()
            ->with(['cliente.ruta', 'items.producto'])
            ->when(! ($validado['incluir_inactivas'] ?? false), fn ($q) => $q->where('activo', true))
            ->when(
                $validado['dia'] ?? null,
                fn ($q, $dia) => $q->whereJsonContains('dias', (int) $dia),
            )
            ->get()
            ->sortBy(fn (RutinaPedido $rutina) => $rutina->cliente?->nombre)
            ->values();

        return RutinaPedidoResource::collection($rutinas);
    }

    public function show(Cliente $cliente): JsonResponse
    {
        $rutina = RutinaPedido::where('cliente_id', $cliente->id)
            ->with('items.producto')
            ->first();

        return response()->json([
            'data' => $rutina ? (new RutinaPedidoResource($rutina))->resolve(request()) : null,
        ]);
    }

    /** Guardar o cambiar la rutina de un cliente: siempre es una sola. */
    public function guardar(Request $request, Cliente $cliente): JsonResponse
    {
        $validado = $request->validate([
            'dias' => ['required', 'array', 'min:1'],
            'dias.*' => ['integer', 'between:1,7'],
            'forma_pago_prevista' => ['required', Rule::in(['contado', 'credito'])],
            'notas' => ['nullable', 'string', 'max:500'],
            'activo' => ['boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.producto_id' => [
                'required',
                Rule::exists('productos', 'id')
                    ->where('empresa_id', $request->user()->empresa_id)
                    ->where('vendible', true)
                    ->whereNull('deleted_at'),
            ],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:9999'],
        ], [
            'dias.required' => 'Escoja al menos un día de la semana.',
            'items.required' => 'Diga qué se le deja y cuánto.',
        ]);

        $rutina = DB::transaction(function () use ($validado, $cliente, $request) {
            $rutina = RutinaPedido::updateOrCreate(
                ['cliente_id' => $cliente->id],
                [
                    'empresa_id' => $request->user()->empresa_id,
                    // Sin duplicados y en orden: lunes antes que jueves.
                    'dias' => collect($validado['dias'])->unique()->sort()->values()->all(),
                    'forma_pago_prevista' => $validado['forma_pago_prevista'],
                    'notas' => $validado['notas'] ?? null,
                    'activo' => $validado['activo'] ?? true,
                ],
            );

            $rutina->items()->delete();

            foreach ($validado['items'] as $item) {
                $rutina->items()->create([
                    'producto_id' => $item['producto_id'],
                    'cantidad' => $item['cantidad'],
                ]);
            }

            return $rutina;
        });

        return response()->json([
            'data' => (new RutinaPedidoResource($rutina->load('items.producto')))->resolve($request),
        ]);
    }

    public function destroy(Cliente $cliente): JsonResponse
    {
        RutinaPedido::where('cliente_id', $cliente->id)->delete();

        return response()->json(['data' => null]);
    }

    /**
     * Armar ahora los pedidos del día, sin esperar a mañana. Sirve el
     * día que se escribe la primera rutina.
     */
    public function armarAhora(GenerarPedidosDeRutina $generar): JsonResponse
    {
        $armados = $generar();

        return response()->json([
            'armados' => $armados,
            'mensaje' => $armados === 1
                ? 'Se armó 1 pedido de rutina.'
                : "Se armaron {$armados} pedidos de rutina.",
        ]);
    }
}
