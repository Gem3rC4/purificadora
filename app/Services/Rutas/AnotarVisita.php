<?php

namespace App\Services\Rutas;

use App\Exceptions\ReglaDeNegocio;
use App\Models\Cliente;
use App\Models\JornadaRuta;
use App\Models\User;
use App\Models\Venta;
use App\Models\VisitaRuta;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Deja anotado que el camión ya pasó por una casa.
 *
 * Hay dos maneras de que una parada quede cerrada: que el repartidor la
 * marque a mano («no estaba», «no quiso») o que le venda, en cuyo caso
 * se cierra sola. La venta pesa más que la marca a mano: si el
 * repartidor tocó «no estaba» y después le acabó vendiendo, lo que
 * queda es la venta.
 */
class AnotarVisita
{
    public function __invoke(
        JornadaRuta $jornada,
        Cliente $cliente,
        string $resultado,
        User $usuario,
        ?string $nota = null,
        ?Venta $venta = null,
        ?string $uuid = null,
        ?Carbon $hora = null,
    ): VisitaRuta {
        if (! in_array($resultado, VisitaRuta::RESULTADOS, true)) {
            throw new ReglaDeNegocio('Ese resultado de visita no existe.', 'resultado');
        }

        // El celular reintenta al recuperar señal; el uuid es lo que
        // hace que la misma parada no se anote dos veces.
        if ($uuid && $yaEstaba = VisitaRuta::where('uuid', $uuid)->first()) {
            return $yaEstaba;
        }

        $existente = VisitaRuta::where('jornada_ruta_id', $jornada->id)
            ->where('cliente_id', $cliente->id)
            ->first();

        // Una venta ya cerró esta parada: una marca a mano que llega
        // tarde no debe borrarla.
        if ($existente?->venta_id && ! $venta) {
            return $existente;
        }

        $valores = [
            'empresa_id' => $jornada->empresa_id,
            'jornada_ruta_id' => $jornada->id,
            'cliente_id' => $cliente->id,
            'resultado' => $resultado,
            'nota' => $nota,
            'venta_id' => $venta?->id ?? $existente?->venta_id,
            'hora' => $hora ?? now(),
            'registrado_por' => $usuario->id,
        ];

        if ($existente) {
            $existente->update($valores);

            return $existente;
        }

        try {
            return VisitaRuta::create($valores + ['uuid' => $uuid]);
        } catch (UniqueConstraintViolationException $e) {
            // Dos envíos del celular entraron a la vez.
            $guardada = VisitaRuta::where('jornada_ruta_id', $jornada->id)
                ->where('cliente_id', $cliente->id)
                ->first();

            if (! $guardada) {
                throw $e;
            }

            return $guardada;
        }
    }
}
