<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarPedidoRequest;
use App\Http\Resources\V1\PedidoResource;
use App\Models\Correlativo;
use App\Models\JornadaRuta;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * El cliente pide por WhatsApp o por teléfono y la planta lo anota aquí.
 * El pedido se asigna a una ruta y se convierte en venta cuando se entrega.
 */
class PedidoController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'estado' => ['nullable', Rule::in([
                Pedido::ESTADO_PENDIENTE,
                Pedido::ESTADO_ASIGNADO,
                Pedido::ESTADO_ENTREGADO,
                Pedido::ESTADO_CANCELADO,
            ])],
            'pendientes' => ['nullable', 'boolean'],
            'cliente_id' => ['nullable', 'integer'],
            'ruta_id' => ['nullable', 'integer'],
            'jornada_ruta_id' => ['nullable', 'integer'],
            'fecha_entrega' => ['nullable', 'date'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $pedidos = Pedido::query()
            ->with(['cliente', 'ruta', 'items.producto'])
            ->when($validado['estado'] ?? null, fn ($q, $estado) => $q->where('estado', $estado))
            ->when($validado['pendientes'] ?? false, fn ($q) => $q->pendientes())
            ->when($validado['cliente_id'] ?? null, fn ($q, $id) => $q->where('cliente_id', $id))
            ->when($validado['ruta_id'] ?? null, fn ($q, $id) => $q->where('ruta_id', $id))
            ->when($validado['jornada_ruta_id'] ?? null, fn ($q, $id) => $q->where('jornada_ruta_id', $id))
            ->when($validado['fecha_entrega'] ?? null, fn ($q, $f) => $q->whereDate('fecha_entrega', $f))
            ->orderBy('fecha_entrega')
            ->orderBy('fecha_pedido')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return PedidoResource::collection($pedidos);
    }

    public function store(GuardarPedidoRequest $request): JsonResponse
    {
        $datos = $request->validated();
        $usuario = $request->user();

        if (! empty($datos['uuid']) && $yaExistia = $this->pedidoConUuid($datos['uuid'])) {
            return (new PedidoResource($yaExistia))
                ->response()
                ->setStatusCode(Response::HTTP_OK);
        }

        try {
            $pedido = $this->crear($datos, $usuario);
        } catch (UniqueConstraintViolationException $e) {
            // Dos reintentos del celular llegaron a la vez.
            $yaGuardado = ! empty($datos['uuid']) ? $this->pedidoConUuid($datos['uuid']) : null;

            if (! $yaGuardado) {
                throw $e;
            }

            return (new PedidoResource($yaGuardado))
                ->response()
                ->setStatusCode(Response::HTTP_OK);
        }

        return (new PedidoResource($pedido->load('cliente', 'ruta', 'items.producto')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    private function pedidoConUuid(string $uuid): ?Pedido
    {
        return Pedido::with('cliente', 'ruta', 'items.producto')
            ->where('uuid', $uuid)
            ->first();
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    private function crear(array $datos, User $usuario): Pedido
    {
        return DB::transaction(function () use ($datos, $usuario) {
            $pedido = Pedido::create([
                'uuid' => $datos['uuid'] ?? null,
                'empresa_id' => $usuario->empresa_id,
                'numero' => Correlativo::siguiente($usuario->empresa_id, Correlativo::PEDIDO),
                'cliente_id' => $datos['cliente_id'],
                'fecha_pedido' => now(),
                'fecha_entrega' => $datos['fecha_entrega'] ?? today(),
                'origen' => $datos['origen'] ?? 'whatsapp',
                'estado' => isset($datos['ruta_id'])
                    ? Pedido::ESTADO_ASIGNADO
                    : Pedido::ESTADO_PENDIENTE,
                'forma_pago_prevista' => $datos['forma_pago_prevista'] ?? 'contado',
                'ruta_id' => $datos['ruta_id'] ?? null,
                'direccion_entrega' => $datos['direccion_entrega'] ?? null,
                'notas' => $datos['notas'] ?? null,
                'registrado_por' => $usuario->id,
            ]);

            $this->guardarItems($pedido, $datos['items']);

            return $pedido->refresh();
        });
    }

    public function show(Pedido $pedido): PedidoResource
    {
        return new PedidoResource($pedido->load('cliente', 'ruta', 'items.producto'));
    }

    public function update(GuardarPedidoRequest $request, Pedido $pedido): PedidoResource
    {
        $this->exigirPedidoAbierto($pedido);

        $datos = $request->validated();

        DB::transaction(function () use ($pedido, $datos) {
            $pedido->update([
                'cliente_id' => $datos['cliente_id'],
                'fecha_entrega' => $datos['fecha_entrega'] ?? $pedido->fecha_entrega,
                'origen' => $datos['origen'] ?? $pedido->origen,
                'forma_pago_prevista' => $datos['forma_pago_prevista'] ?? $pedido->forma_pago_prevista,
                'direccion_entrega' => $datos['direccion_entrega'] ?? null,
                'notas' => $datos['notas'] ?? null,
            ]);

            $pedido->items()->delete();
            $this->guardarItems($pedido, $datos['items']);
        });

        return new PedidoResource($pedido->fresh()->load('cliente', 'ruta', 'items.producto'));
    }

    /** Mete el pedido en la ruta del día para que el repartidor lo vea. */
    public function asignar(Request $request, Pedido $pedido): PedidoResource
    {
        $this->exigirPedidoAbierto($pedido);

        $empresaId = $request->user()->empresa_id;

        $validado = $request->validate([
            'ruta_id' => [
                'required_without:jornada_ruta_id',
                Rule::exists('rutas', 'id')->where('empresa_id', $empresaId),
            ],
            'jornada_ruta_id' => [
                'nullable',
                Rule::exists('jornadas_ruta', 'id')->where('empresa_id', $empresaId),
            ],
        ]);

        $jornada = isset($validado['jornada_ruta_id'])
            ? JornadaRuta::findOrFail($validado['jornada_ruta_id'])
            : null;

        if ($jornada?->estaCerrada()) {
            throw new ReglaDeNegocio('Esa ruta ya está cerrada.', 'jornada_ruta_id');
        }

        $pedido->update([
            'ruta_id' => $validado['ruta_id'] ?? $jornada?->ruta_id,
            'jornada_ruta_id' => $jornada?->id,
            'estado' => Pedido::ESTADO_ASIGNADO,
        ]);

        return new PedidoResource($pedido->load('cliente', 'ruta', 'items.producto'));
    }

    public function cancelar(Request $request, Pedido $pedido): PedidoResource
    {
        $this->exigirPedidoAbierto($pedido);

        $validado = $request->validate([
            'motivo' => ['nullable', 'string', 'max:255'],
        ]);

        $pedido->update([
            'estado' => Pedido::ESTADO_CANCELADO,
            'notas' => trim(($pedido->notas ?? '')."\nCancelado: ".($validado['motivo'] ?? 'sin motivo')),
        ]);

        return new PedidoResource($pedido->load('cliente', 'ruta', 'items.producto'));
    }

    /** Un pedido ya entregado tiene una venta detrás: se anula la venta. */
    public function destroy(Pedido $pedido): JsonResponse
    {
        $this->exigirPedidoAbierto($pedido);

        $pedido->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    private function exigirPedidoAbierto(Pedido $pedido): void
    {
        if ($pedido->estado === Pedido::ESTADO_ENTREGADO) {
            throw new ReglaDeNegocio(
                'Ese pedido ya fue entregado. Para corregirlo, anule la venta.',
            );
        }

        if ($pedido->estado === Pedido::ESTADO_CANCELADO) {
            throw new ReglaDeNegocio('Ese pedido está cancelado.');
        }
    }

    /**
     * @param  list<array{producto_id: int, cantidad: int}>  $items
     */
    private function guardarItems(Pedido $pedido, array $items): void
    {
        $productos = Producto::whereIn('id', array_column($items, 'producto_id'))
            ->get()
            ->keyBy('id');

        $total = 0.0;

        foreach ($items as $item) {
            $producto = $productos->get($item['producto_id']);
            $precio = $producto->precioPara($pedido->cliente);
            $importe = round($precio * $item['cantidad'], 2);
            $total += $importe;

            $pedido->items()->create([
                'producto_id' => $producto->id,
                'cantidad' => $item['cantidad'],
                'precio_unitario' => $precio,
                'importe' => $importe,
            ]);
        }

        $pedido->update(['total_estimado' => round($total, 2)]);
    }
}
