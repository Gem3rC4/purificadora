<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\RegistrarCobroRequest;
use App\Http\Resources\V1\CobroResource;
use App\Models\Cobro;
use App\Services\Caja\ExigirCajaAbierta;
use App\Services\Creditos\AnularCobro;
use App\Services\Creditos\RegistrarCobro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class CobroController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'cliente_id' => ['nullable', 'integer'],
            'jornada_ruta_id' => ['nullable', 'integer'],
            'forma_pago' => ['nullable', Rule::in(['efectivo', 'transferencia', 'deposito', 'cheque'])],
            'incluir_anulados' => ['nullable', 'boolean'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $cobros = Cobro::query()
            ->with('cliente')
            ->when($validado['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha_hora', '>=', $d))
            ->when($validado['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha_hora', '<=', $h))
            ->when($validado['cliente_id'] ?? null, fn ($q, $id) => $q->where('cliente_id', $id))
            ->when($validado['jornada_ruta_id'] ?? null, fn ($q, $id) => $q->where('jornada_ruta_id', $id))
            ->when($validado['forma_pago'] ?? null, fn ($q, $f) => $q->where('forma_pago', $f))
            ->when(
                ! ($validado['incluir_anulados'] ?? false),
                fn ($q) => $q->where('estado', 'activo'),
            )
            ->latest('fecha_hora')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return CobroResource::collection($cobros);
    }

    public function store(
        RegistrarCobroRequest $request,
        RegistrarCobro $registrarCobro,
        ExigirCajaAbierta $exigirCajaAbierta,
    ): JsonResponse {
        $datos = $request->validated();

        // Un cobro en el mostrador es dinero que entra a la gaveta.
        if (blank($datos['jornada_ruta_id'] ?? null)) {
            $exigirCajaAbierta(today()->toDateString());
        }

        $yaExistia = ! empty($datos['uuid']) && Cobro::where('uuid', $datos['uuid'])->exists();

        $cobro = $registrarCobro($datos, $request->user());

        return (new CobroResource($cobro))
            ->response()
            ->setStatusCode($yaExistia ? Response::HTTP_OK : Response::HTTP_CREATED);
    }

    public function show(Cobro $cobro): CobroResource
    {
        return new CobroResource($cobro->load('cliente', 'aplicaciones.cargo'));
    }

    public function anular(Request $request, Cobro $cobro, AnularCobro $anularCobro): CobroResource
    {
        $validado = $request->validate([
            'motivo' => ['required', 'string', 'min:4', 'max:255'],
        ]);

        return new CobroResource(
            $anularCobro($cobro, $request->user(), $validado['motivo']),
        );
    }
}
