<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\AnularVentaRequest;
use App\Http\Requests\V1\RegistrarVentaRequest;
use App\Http\Resources\V1\VentaResource;
use App\Models\Venta;
use App\Services\Ventas\AnularVenta;
use App\Services\Ventas\DatosVenta;
use App\Services\Ventas\RegistrarVenta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class VentaController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'cliente_id' => ['nullable', 'integer'],
            'jornada_ruta_id' => ['nullable', 'integer'],
            'canal' => ['nullable', Rule::in([Venta::CANAL_PLANTA, Venta::CANAL_RUTA])],
            'forma_pago' => ['nullable', Rule::in([
                Venta::PAGO_CONTADO,
                Venta::PAGO_CREDITO,
                Venta::PAGO_MIXTO,
            ])],
            'incluir_anuladas' => ['nullable', 'boolean'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $ventas = Venta::query()
            ->with(['cliente', 'items.producto'])
            ->when($validado['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha_hora', '>=', $d))
            ->when($validado['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha_hora', '<=', $h))
            ->when($validado['cliente_id'] ?? null, fn ($q, $id) => $q->where('cliente_id', $id))
            ->when($validado['jornada_ruta_id'] ?? null, fn ($q, $id) => $q->where('jornada_ruta_id', $id))
            ->when($validado['canal'] ?? null, fn ($q, $c) => $q->where('canal', $c))
            ->when($validado['forma_pago'] ?? null, fn ($q, $f) => $q->where('forma_pago', $f))
            ->when(! ($validado['incluir_anuladas'] ?? false), fn ($q) => $q->activas())
            ->latest('fecha_hora')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return VentaResource::collection($ventas);
    }

    /**
     * Registra la venta. Si llega un uuid que ya existe (la app del
     * repartidor reintentando tras recuperar señal), devuelve la venta que
     * ya estaba guardada en vez de duplicarla.
     */
    public function store(RegistrarVentaRequest $request, RegistrarVenta $registrarVenta): JsonResponse
    {
        $datos = DatosVenta::desdeArray($request->validated());

        $yaExistia = $datos->uuid && Venta::where('uuid', $datos->uuid)->exists();

        $venta = $registrarVenta($datos, $request->user());

        return (new VentaResource($venta))
            ->response()
            ->setStatusCode($yaExistia ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function show(Venta $venta): VentaResource
    {
        return new VentaResource($venta->load('cliente', 'items.producto'));
    }

    /** No se borran ventas: se anulan, dejando el motivo y los reversos. */
    public function anular(AnularVentaRequest $request, Venta $venta, AnularVenta $anularVenta): VentaResource
    {
        $anulada = $anularVenta($venta, $request->user(), $request->string('motivo')->value());

        return new VentaResource($anulada);
    }
}
