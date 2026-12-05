<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\V1\AbrirJornadaRequest;
use App\Http\Requests\V1\CerrarJornadaRequest;
use App\Http\Requests\V1\RegistrarRegresoRequest;
use App\Http\Resources\V1\JornadaRutaResource;
use App\Models\Empleado;
use App\Models\JornadaRuta;
use App\Services\Rutas\AnularJornada;
use App\Services\Rutas\CargarCamion;
use App\Services\Rutas\CerrarJornada;
use App\Services\Rutas\ReabrirJornada;
use App\Services\Rutas\RegistrarRegreso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * El ciclo de una ruta: se carga el camión, sale, regresa, se cuenta el
 * efectivo y se cierra resolviendo el faltante.
 */
class JornadaRutaController extends Controller
{
    /** Alimenta el bloque «Rutas de hoy y cuadre de caja» del inicio. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $validado = $request->validate([
            'fecha' => ['nullable', 'date'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'ruta_id' => ['nullable', 'integer'],
            'repartidor_id' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in([
                JornadaRuta::ESTADO_CARGADA,
                JornadaRuta::ESTADO_EN_RUTA,
                JornadaRuta::ESTADO_EN_CUADRE,
                JornadaRuta::ESTADO_CERRADA,
                JornadaRuta::ESTADO_ANULADA,
            ])],
            'con_faltante' => ['nullable', 'boolean'],
            'por_pagina' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        // Sin filtros de fecha, la pantalla de inicio quiere las de hoy.
        $sinRangoDeFechas = ! isset($validado['desde']) && ! isset($validado['hasta']);

        $jornadas = JornadaRuta::query()
            // El ayudante hace falta en la pantalla de cargar: quien ya
            // salió de ayudante tampoco puede salir manejando otra.
            ->with(['ruta', 'repartidor', 'ayudante', 'vehiculo'])
            // El faltante de un compañero es información de planilla: el
            // repartidor solo ve las rutas en las que va él.
            ->when($this->empleadoDelRepartidor($request), fn ($q, $empleadoId) => $q
                ->where(fn ($sub) => $sub
                    ->where('repartidor_id', $empleadoId)
                    ->orWhere('ayudante_id', $empleadoId)))
            ->when(
                $sinRangoDeFechas,
                fn ($q) => $q->whereDate('fecha', $validado['fecha'] ?? today()),
            )
            ->when($validado['desde'] ?? null, fn ($q, $d) => $q->whereDate('fecha', '>=', $d))
            ->when($validado['hasta'] ?? null, fn ($q, $h) => $q->whereDate('fecha', '<=', $h))
            ->when($validado['ruta_id'] ?? null, fn ($q, $id) => $q->where('ruta_id', $id))
            ->when($validado['repartidor_id'] ?? null, fn ($q, $id) => $q->where('repartidor_id', $id))
            ->when($validado['estado'] ?? null, fn ($q, $e) => $q->where('estado', $e))
            ->when($validado['con_faltante'] ?? false, fn ($q) => $q->where('faltante', '>', 0))
            ->orderBy('fecha', 'desc')
            ->orderBy('ruta_id')
            ->paginate($validado['por_pagina'] ?? 50)
            ->withQueryString();

        return JornadaRutaResource::collection($jornadas);
    }

    public function show(Request $request, JornadaRuta $jornada): JornadaRutaResource
    {
        $jornada->exigirQuePuedaOperarla($request->user());

        return $this->jornadaCompleta($jornada);
    }

    /**
     * La jornada con todo lo que la pantalla de cuadre necesita.
     *
     * Las operaciones que la modifican devuelven esto mismo: si una
     * respuesta trajera menos relaciones, la pantalla perdería las
     * entregas al guardar el regreso.
     */
    private function jornadaCompleta(JornadaRuta $jornada): JornadaRutaResource
    {
        $jornada->load([
            'ruta', 'repartidor', 'ayudante', 'vehiculo',
            'carga.producto', 'conteoEfectivo',
            'ventas.cliente', 'ventas.items.producto',
            'visitas.cliente',
        ]);

        // Cuántas casas tiene la ruta: es el denominador de «32 de 80».
        $jornada->ruta?->loadCount(['clientes' => fn ($q) => $q->where('activo', true)]);

        return new JornadaRutaResource($jornada);
    }

    /**
     * El id de empleado cuando quien consulta es un repartidor; null para
     * la oficina, que ve todas las rutas.
     */
    private function empleadoDelRepartidor(Request $request): ?int
    {
        $usuario = $request->user();

        if (! $usuario->esRepartidor()) {
            return null;
        }

        return Empleado::withoutGlobalScopes()
            ->where('user_id', $usuario->id)
            ->where('empresa_id', $usuario->empresa_id)
            ->value('id') ?? 0;   // 0 no coincide con nadie: no ve ninguna
    }

    /** Cargar camión: abre la jornada y saca el producto de la bodega. */
    public function store(AbrirJornadaRequest $request, CargarCamion $cargarCamion): JsonResponse
    {
        $jornada = $cargarCamion($request->validated(), $request->user());

        return (new JornadaRutaResource($jornada))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    /** Recarga a media ruta, sin cerrar la jornada. */
    public function recargar(Request $request, JornadaRuta $jornada, CargarCamion $cargarCamion): JornadaRutaResource
    {
        $empresaId = $request->user()->empresa_id;

        $validado = $request->validate([
            'carga' => ['required', 'array', 'min:1'],
            'carga.*.producto_id' => [
                'required',
                Rule::exists('productos', 'id')->where('empresa_id', $empresaId),
            ],
            'carga.*.cantidad' => ['required', 'integer', 'min:1', 'max:99999'],
        ]);

        return $this->jornadaCompleta(
            $cargarCamion->recargar($jornada, $validado['carga'], $request->user()),
        );
    }

    /** El camión volvió: se cuenta el producto y el efectivo. */
    public function regreso(
        RegistrarRegresoRequest $request,
        JornadaRuta $jornada,
        RegistrarRegreso $registrarRegreso,
    ): JornadaRutaResource {
        return $this->jornadaCompleta(
            $registrarRegreso($jornada, $request->validated(), $request->user()),
        );
    }

    public function cerrar(
        CerrarJornadaRequest $request,
        JornadaRuta $jornada,
        CerrarJornada $cerrarJornada,
    ): JornadaRutaResource {
        return $this->jornadaCompleta(
            $cerrarJornada($jornada, $request->validated(), $request->user()),
        );
    }

    /** Solo el dueño reabre un cuadre, y queda escrito por qué. */
    public function reabrir(Request $request, JornadaRuta $jornada, ReabrirJornada $reabrirJornada): JornadaRutaResource
    {
        $validado = $request->validate([
            'motivo' => ['required', 'string', 'min:4', 'max:255'],
        ]);

        return $this->jornadaCompleta(
            $reabrirJornada($jornada, $validado['motivo'], $request->user()),
        );
    }

    /** Una ruta que salió por error y no vendió nada. */
    public function anular(Request $request, JornadaRuta $jornada, AnularJornada $anularJornada): JornadaRutaResource
    {
        $validado = $request->validate([
            'motivo' => ['required', 'string', 'min:4', 'max:255'],
        ]);

        return $this->jornadaCompleta(
            $anularJornada($jornada, $validado['motivo'], $request->user()),
        );
    }
}
