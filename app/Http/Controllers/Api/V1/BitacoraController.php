<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\BitacoraResource;
use App\Models\Bitacora;
use App\Models\User;
use App\Observers\AnotarEnBitacora;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Quién cambió qué.
 *
 * Es del dueño, no del mostrador: la bitácora sirve justamente para
 * revisar a quien tiene acceso al sistema.
 */
class BitacoraController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'user_id' => ['nullable', 'integer'],
            'sobre' => ['nullable', Rule::in(array_values(AnotarEnBitacora::VIGILADOS))],
            'accion' => ['nullable', Rule::in([
                Bitacora::ACCION_CREO,
                Bitacora::ACCION_CAMBIO,
                Bitacora::ACCION_ELIMINO,
            ])],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $lineas = Bitacora::query()
            ->with('usuario')
            ->when($validado['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha_hora', '>=', $d))
            ->when($validado['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha_hora', '<=', $h))
            ->when($validado['user_id'] ?? null, fn ($q, $id) => $q->where('user_id', $id))
            ->when($validado['sobre'] ?? null, fn ($q, $s) => $q->where('sobre', $s))
            ->when($validado['accion'] ?? null, fn ($q, $a) => $q->where('accion', $a))
            ->orderByDesc('fecha_hora')
            ->orderByDesc('id')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return BitacoraResource::collection($lineas);
    }

    /** Con qué se llenan los filtros de la pantalla. */
    public function filtros(Request $request): JsonResponse
    {
        // Las cuentas se buscan a mano por empresa: User no lleva el
        // filtro automático, porque el login tiene que buscarlas antes de
        // saber de qué purificadora es quien entra.
        $usuarios = User::query()
            ->where('empresa_id', $request->user()->empresa_id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return response()->json([
            'data' => [
                'usuarios' => $usuarios->map(fn (User $u) => ['id' => $u->id, 'nombre' => $u->name]),
                'sobre' => array_values(AnotarEnBitacora::VIGILADOS),
            ],
        ]);
    }
}
