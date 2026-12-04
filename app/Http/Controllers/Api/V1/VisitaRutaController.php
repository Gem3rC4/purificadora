<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ReglaDeNegocio;
use App\Http\Controllers\Controller;
use App\Http\Requests\V1\AnotarVisitaRequest;
use App\Http\Resources\V1\VisitaRutaResource;
use App\Models\Cliente;
use App\Models\JornadaRuta;
use App\Models\VisitaRuta;
use App\Services\Rutas\AnotarVisita;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

class VisitaRutaController extends Controller
{
    /**
     * Las paradas ya anotadas de una salida. El celular las baja junto
     * con el día: si se reinstala la app a media mañana, el repartidor
     * no puede perder por dónde iba.
     */
    public function index(JornadaRuta $jornada): AnonymousResourceCollection
    {
        $jornada->exigirQuePuedaOperarla(request()->user());

        $visitas = VisitaRuta::where('jornada_ruta_id', $jornada->id)
            ->with('cliente')
            ->orderBy('hora')
            ->get();

        return VisitaRutaResource::collection($visitas);
    }

    public function store(AnotarVisitaRequest $request, AnotarVisita $anotarVisita): JsonResponse
    {
        $datos = $request->validated();

        $jornada = JornadaRuta::findOrFail($datos['jornada_ruta_id']);
        $jornada->exigirQuePuedaOperarla($request->user());

        if (in_array($jornada->estado, [JornadaRuta::ESTADO_CERRADA, JornadaRuta::ESTADO_ANULADA], true)) {
            throw new ReglaDeNegocio(
                'Esta ruta ya está cerrada. Pida al administrador que la reabra.',
                'jornada_ruta_id',
            );
        }

        $yaEstaba = isset($datos['uuid']) && VisitaRuta::where('uuid', $datos['uuid'])->exists();

        $visita = $anotarVisita(
            jornada: $jornada,
            cliente: Cliente::findOrFail($datos['cliente_id']),
            resultado: $datos['resultado'],
            usuario: $request->user(),
            nota: $datos['nota'] ?? null,
            uuid: $datos['uuid'] ?? null,
            hora: isset($datos['hora']) ? Carbon::parse($datos['hora']) : null,
        );

        return (new VisitaRutaResource($visita->load('cliente')))
            ->response()
            ->setStatusCode($yaEstaba ? Response::HTTP_OK : Response::HTTP_CREATED);
    }
}
