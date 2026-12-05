<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\GuardarClienteRequest;
use App\Http\Resources\V1\ClienteResource;
use App\Models\Cliente;
use App\Models\PrecioCliente;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ClienteController extends Controller
{
    /**
     * Listado con los filtros que pide el día a día: buscar por nombre o
     * teléfono, ver los de una ruta, los que deben, o los que tienen
     * garrafones sin devolver.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'ruta_id' => ['nullable', 'integer'],
            'tipo' => ['nullable', Rule::in(['casa', 'tienda', 'empresa', 'institucion'])],
            'con_saldo' => ['nullable', 'boolean'],
            'con_garrafones' => ['nullable', 'boolean'],
            'incluir_inactivos' => ['nullable', 'boolean'],
            // Los que dejaron de comprar: se pierden en silencio.
            'sin_comprar_dias' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'con_precios' => ['nullable', 'boolean'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $clientes = Cliente::query()
            ->with('ruta')
            // La app del repartidor se los lleva al celular: sin ellos
            // cobraría el precio de lista a quien tiene precio pactado.
            ->when($validado['con_precios'] ?? false, fn ($q) => $q->with('precios.producto'))
            ->when(
                filled($validado['buscar'] ?? null),
                fn ($query) => $query->where(function ($q) use ($validado) {
                    $termino = '%'.$validado['buscar'].'%';
                    $q->whereRaw('unaccent(nombre) ilike unaccent(?)', [$termino])
                        ->orWhere('codigo', 'ilike', $termino)
                        ->orWhere('telefono', 'like', $termino)
                        ->orWhereRaw('unaccent(direccion) ilike unaccent(?)', [$termino]);
                }),
            )
            ->when($validado['ruta_id'] ?? null, fn ($q, $rutaId) => $q->where('ruta_id', $rutaId))
            ->when($validado['tipo'] ?? null, fn ($q, $tipo) => $q->where('tipo', $tipo))
            ->when($validado['con_saldo'] ?? false, fn ($q) => $q->where('saldo_credito', '>', 0))
            ->when($validado['con_garrafones'] ?? false, fn ($q) => $q->where('garrafones_prestados', '>', 0))
            ->when(
                $validado['sin_comprar_dias'] ?? null,
                fn ($q, $dias) => $this->dejaronDeComprar($q, (int) $dias),
            )
            // La última compra se enseña siempre: sin ella la lista de
            // dormidos no dice desde cuándo.
            ->withMax(['ventas as ultima_compra' => fn ($q) => $q->activas()], 'fecha_hora')
            ->when(! ($validado['incluir_inactivos'] ?? false), fn ($q) => $q->activos())
            ->orderBy('orden_en_ruta')
            ->orderBy('nombre')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return ClienteResource::collection($clientes);
    }

    /**
     * Los que no compran desde hace tanto.
     *
     * Cuenta también al que nunca compró, siempre que lleve dado de alta
     * más de ese tiempo: un cliente que se anotó hace tres meses y nunca
     * pidió agua está igual de perdido que el que dejó de pedir.
     *
     * @param  Builder<Cliente>  $consulta
     */
    private function dejaronDeComprar($consulta, int $dias): void
    {
        $corte = now()->subDays($dias);

        $consulta->where(function ($q) use ($corte) {
            $q->whereDoesntHave('ventas', fn ($v) => $v->activas()->where('fecha_hora', '>=', $corte))
                ->where(function ($sub) use ($corte) {
                    $sub->whereHas('ventas', fn ($v) => $v->activas())
                        ->orWhere('created_at', '<', $corte);
                });
        })
            ->reorder()
            ->orderByRaw('ultima_compra asc nulls last');
    }

    public function store(GuardarClienteRequest $request): JsonResponse
    {
        // refresh() trae los valores por defecto de la base: sin él, la
        // respuesta del alta devuelve nulos donde el GET devuelve ceros.
        $cliente = Cliente::create($request->validated())->refresh();

        return (new ClienteResource($cliente->load('ruta')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /**
     * La casa nueva que el repartidor encuentra en la calle.
     *
     * Antes tenía que llamar a la planta o anotarla en un papel que se
     * perdía. Se da de alta con lo poco que se sabe parado en la
     * puerta: el nombre, dónde es y el teléfono. Lo demás —el crédito,
     * los precios pactados— lo pone la oficina después, que es quien
     * decide a quién se le fía.
     */
    public function crearDesdeLaRuta(Request $request): JsonResponse
    {
        $validado = $request->validate([
            // Lo pone el celular: si el alta se manda dos veces porque
            // se cortó la señal, se crea un solo cliente.
            'uuid' => ['nullable', 'uuid'],
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:30'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'referencia' => ['nullable', 'string', 'max:255'],
            'tipo' => ['nullable', Rule::in(['casa', 'tienda', 'empresa', 'institucion'])],
            'ruta_id' => [
                'nullable',
                Rule::exists('rutas', 'id')->where('empresa_id', $request->user()->empresa_id),
            ],
            'latitud' => ['nullable', 'numeric', 'between:-90,90'],
            'longitud' => ['nullable', 'numeric', 'between:-180,180'],
            'notas' => ['nullable', 'string', 'max:500'],
        ], [
            'nombre.required' => 'Escriba al menos el nombre de la casa.',
        ]);

        if (filled($validado['uuid'] ?? null)) {
            $yaEstaba = Cliente::withTrashed()->where('uuid', $validado['uuid'])->first();

            if ($yaEstaba) {
                return (new ClienteResource($yaEstaba->load('ruta')))
                    ->response()
                    ->setStatusCode(Response::HTTP_CREATED);
            }
        }

        $cliente = Cliente::create([
            ...$validado,
            'empresa_id' => $request->user()->empresa_id,
            'tipo' => $validado['tipo'] ?? 'casa',
            // Al que acaba de aparecer no se le fía hasta que la oficina
            // lo autorice: el repartidor no decide eso en la puerta.
            'permite_credito' => false,
            'activo' => true,
        ])->refresh();

        return (new ClienteResource($cliente->load('ruta')))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Cliente $cliente): ClienteResource
    {
        // La última compra también aquí: esta es la pantalla que se abre
        // antes de llamar al cliente, y es justo el dato que uno quiere
        // tener a la vista en ese momento.
        $cliente->loadMax(['ventas as ultima_compra' => fn ($q) => $q->activas()], 'fecha_hora');

        return new ClienteResource(
            $cliente->load(['ruta', 'precios.producto', 'cargosVencidos']),
        );
    }

    public function update(GuardarClienteRequest $request, Cliente $cliente): ClienteResource
    {
        $cliente->update($request->validated());

        return new ClienteResource($cliente->load('ruta'));
    }

    /**
     * No se borra un cliente con cuenta abierta: su historial sostiene el
     * saldo y los garrafones prestados. Se desactiva.
     */
    public function destroy(Cliente $cliente): JsonResponse
    {
        if ((float) $cliente->saldo_credito > 0 || $cliente->garrafones_prestados > 0) {
            return response()->json([
                'message' => 'No se puede eliminar un cliente con saldo pendiente o garrafones sin devolver. Desactívelo en su lugar.',
            ], Response::HTTP_CONFLICT);
        }

        $cliente->delete();

        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    /**
     * Reemplaza los precios pactados del cliente. Un precio igual al de
     * lista no se guarda: se borra para que el cliente siga el precio base.
     */
    public function actualizarPrecios(Request $request, Cliente $cliente): ClienteResource
    {
        $empresaId = $request->user()->empresa_id;

        $validado = $request->validate([
            'precios' => ['present', 'array'],
            'precios.*.producto_id' => [
                'required',
                Rule::exists('productos', 'id')->where('empresa_id', $empresaId),
            ],
            'precios.*.precio' => ['required', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($cliente, $validado) {
            $cliente->precios()->delete();

            foreach ($validado['precios'] as $fila) {
                PrecioCliente::create([
                    'cliente_id' => $cliente->id,
                    'producto_id' => $fila['producto_id'],
                    'precio' => $fila['precio'],
                ]);
            }
        });

        return new ClienteResource($cliente->load('precios.producto', 'ruta'));
    }
}
