<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CorteCajaResource;
use App\Models\ConteoCaja;
use App\Models\CorteCaja;
use App\Services\Caja\CerrarCorteCaja;
use App\Services\Caja\RecalcularCorteCaja;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * La caja del mostrador.
 *
 * El corte del día se crea solo la primera vez que alguien lo abre: en
 * una purificadora nadie va a entrar a «crear el corte de hoy» antes de
 * vender, y si hubiera que hacerlo, el día que se olvide no habría
 * dónde anotar lo que se vendió.
 */
class CorteCajaController extends Controller
{
    public function __construct(
        private readonly RecalcularCorteCaja $recalcular,
        private readonly CerrarCorteCaja $cerrar,
    ) {}

    /** Los cortes de los últimos días, para revisar hacia atrás. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'estado' => ['nullable', Rule::in([CorteCaja::ESTADO_ABIERTA, CorteCaja::ESTADO_CERRADA])],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        $cortes = CorteCaja::query()
            ->with(['responsable', 'cerradaPor'])
            ->when($validado['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha', '>=', $d))
            ->when($validado['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha', '<=', $h))
            ->when($validado['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
            ->orderByDesc('fecha')
            ->paginate($validado['por_pagina'] ?? 30)
            ->withQueryString();

        return CorteCajaResource::collection($cortes);
    }

    /** El corte de un día: el de hoy si no dicen otra cosa. */
    public function show(Request $request): CorteCajaResource
    {
        $validado = $request->validate([
            'fecha' => ['nullable', 'date', 'before_or_equal:today'],
        ]);

        $fecha = Carbon::parse($validado['fecha'] ?? today()->toDateString())->startOfDay();

        $corte = $this->delDia($request, $fecha);

        // Una caja cerrada ya está firmada: no se vuelve a calcular, o
        // una venta registrada tarde le cambiaría el cuadre por detrás.
        if (! $corte->estaCerrada()) {
            ($this->recalcular)($corte);
        }

        return new CorteCajaResource($corte->fresh()->load('conteo', 'responsable', 'cerradaPor'));
    }

    /** El vuelto con el que amanece la caja. */
    public function fondo(Request $request, CorteCaja $corte): CorteCajaResource
    {
        $this->exigirAbierta($corte);

        $validado = $request->validate([
            'fondo_inicial' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);

        $corte->update(['fondo_inicial' => $validado['fondo_inicial']]);

        ($this->recalcular)($corte);

        return new CorteCajaResource($corte->fresh()->load('conteo'));
    }

    /** El conteo de la gaveta, billete por billete. */
    public function conteo(Request $request, CorteCaja $corte): CorteCajaResource
    {
        $this->exigirAbierta($corte);

        $validado = $request->validate([
            'conteo' => ['required', 'array', 'min:1'],
            'conteo.*.denominacion' => ['required', 'numeric', 'min:0.01', 'max:1000'],
            'conteo.*.cantidad' => ['required', 'integer', 'min:0', 'max:100000'],
        ]);

        DB::transaction(function () use ($corte, $validado) {
            $corte->conteo()->delete();

            foreach ($validado['conteo'] as $linea) {
                if ((int) $linea['cantidad'] === 0) {
                    continue;
                }

                ConteoCaja::create([
                    'corte_caja_id' => $corte->id,
                    'denominacion' => $linea['denominacion'],
                    'cantidad' => $linea['cantidad'],
                    'subtotal' => round((float) $linea['denominacion'] * (int) $linea['cantidad'], 2),
                ]);
            }
        });

        ($this->recalcular)($corte);

        return new CorteCajaResource($corte->fresh()->load('conteo'));
    }

    public function cerrarCorte(Request $request, CorteCaja $corte): CorteCajaResource
    {
        $validado = $request->validate([
            'resolucion_faltante' => ['nullable', Rule::in([
                CorteCaja::RESOLUCION_DESCUENTO,
                CorteCaja::RESOLUCION_PERDIDA,
            ])],
            'responsable_id' => [
                'nullable',
                Rule::exists('empleados', 'id')
                    ->where('empresa_id', $request->user()->empresa_id)
                    ->whereNull('deleted_at'),
            ],
            'nota_cierre' => ['nullable', 'string', 'max:1000'],
        ]);

        return new CorteCajaResource(($this->cerrar)($corte, $validado, $request->user()));
    }

    /** Reabrir una caja ya firmada es solo del dueño. */
    public function reabrir(Request $request, CorteCaja $corte): CorteCajaResource
    {
        if (! $corte->estaCerrada()) {
            throw new ReglaDeNegocio('Esta caja no está cerrada.');
        }

        $corte->update([
            'estado' => CorteCaja::ESTADO_ABIERTA,
            'resolucion_faltante' => null,
            'cerrada_por' => null,
            'cerrada_at' => null,
        ]);

        ($this->recalcular)($corte);

        return new CorteCajaResource($corte->fresh()->load('conteo', 'responsable'));
    }

    /**
     * El corte del día, creándolo la primera vez que se pide.
     */
    private function delDia(Request $request, Carbon $fecha): CorteCaja
    {
        return CorteCaja::firstOrCreate(
            ['empresa_id' => $request->user()->empresa_id, 'fecha' => $fecha->toDateString()],
            ['estado' => CorteCaja::ESTADO_ABIERTA],
        );
    }

    private function exigirAbierta(CorteCaja $corte): void
    {
        if ($corte->estaCerrada()) {
            throw new ReglaDeNegocio(
                'Esta caja ya está cerrada. Pida al administrador que la reabra.',
            );
        }
    }
}
